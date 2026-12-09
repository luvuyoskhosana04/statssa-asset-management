(function () {
    'use strict';
    var root = document.getElementById('receiving-workspace');
    if (!root || !root.classList.contains('barcode-intake')) return;
    var copy = JSON.parse(root.dataset.copy), modelIds = JSON.parse(root.dataset.modelIds);
    var items = [], activeId = null, key = crypto.randomUUID(), busy = false, leaving = false, controls = [], savedSnapshot = '', pending = 0, epoch = 0, scanQueue = Promise.resolve(), entryRevision = 0;
    var el = function (name) { return document.getElementById('receive-' + name); };
    var replace = function (text, values) { return Object.keys(values).reduce(function (out, name) { return out.replace(':' + name, values[name]); }, text); };
    var scannerInput = el('barcode'), conditions = JSON.parse(root.dataset.conditions);
    var deliveryFields = {
        invoice_number: 'invoice-number', delivery_date: 'delivery-date', warranty_start: 'warranty-start', warranty_end: 'warranty-end',
        condition: 'condition', destination: 'destination', custodian: 'custodian', personnel_number: 'personnel-number'
    };
    var endUserFields = root.querySelectorAll('[data-receive-end-user]');
    var officeInput = el('office'), orderInput = el('order'), modelInput = el('model');
    var modelPlaceholder = modelInput.options[0], modelsOnOrder = [], lookupKey = null, lookupPromise, lookupVersion = 0;

    function syncOfficeDetails() {
        var selected = officeInput.selectedOptions[0];
        el('department').value = selected?.dataset.department || '';
        el('responsible-employee-number').value = selected?.dataset.official || '';
    }

    function renderOrderDetails() {
        var model = modelsOnOrder.find(function (row) { return String(row.model_id) === modelInput.value; });
        el('expected').value = model?.expected ?? (modelsOnOrder.length ? modelsOnOrder.reduce(function (total, row) { return total + row.expected; }, 0) : '');
        el('supplier').value = model?.supplier_name || '';
        el('purchase-date').value = model?.purchase_date || '';
        var currency = model?.currency === 'ZAR' ? 'R' : model?.currency;
        el('unit-price').value = model?.unit_price != null ? [currency, model.unit_price].filter(Boolean).join(' ') : '';
        sync();
    }

    function setOrderModels(rows, preferredModel) {
        modelsOnOrder = rows;
        modelInput.replaceChildren(modelPlaceholder, ...rows.map(function (row) { return new Option(row.label, row.model_id); }));
        modelInput.disabled = rows.length === 0;
        modelInput.required = rows.length > 0;
        modelInput.value = rows.length === 1 ? rows[0].model_id : (preferredModel || '');
        if (modelInput.selectedIndex < 0) modelInput.value = '';
        renderOrderDetails();
    }

    function orderFeedback(text) {
        el('order-feedback').textContent = text;
        el('order-feedback').hidden = !text;
    }

    function loadOrder(preferredModel) {
        var number = orderInput.value.trim();
        var company = el('company').value;
        var currentKey = JSON.stringify([number, company]);
        if (lookupKey === currentKey) return lookupPromise;
        lookupKey = currentKey;
        var version = ++lookupVersion;
        setOrderModels([]);
        orderInput.setCustomValidity('');
        orderFeedback('');
        lookupPromise = (async function () {
            if (!number) return;
            orderDetails.open = true;
            orderFeedback(copy.order_details_loading);
            var url = new URL(root.dataset.orderDetails);
            url.searchParams.set('order_number', number);
            if (company) url.searchParams.set('company_id', company);
            try {
                var response = await fetch(url, {headers: {'Accept': 'application/json'}});
                if (!response.ok) throw new Error();
                var rows = await response.json();
                if (version !== lookupVersion) return;
                setOrderModels(rows, preferredModel);
                orderFeedback(rows.length ? '' : copy.order_details_empty);
            } catch (error) {
                if (version !== lookupVersion) return;
                orderFeedback(copy.order_details_error);
                orderInput.setCustomValidity(copy.order_details_error);
                lookupKey = null;
            }
        })();
        return lookupPromise;
    }

    function syncDestination() {
        var specificUser = el('destination').value === 'end_user';
        endUserFields.forEach(function (group) {
            group.hidden = !specificUser;
            group.querySelector('input').disabled = !specificUser;
        });
        el('custodian').required = specificUser;
    }

    function restoreDelivery(details) {
        Object.entries(deliveryFields).forEach(function ([field, id]) {
            el(id).value = details[field] ?? '';
        });
        // Early drafts stored the end-user without an explicit destination.
        el('destination').value = details.destination || (details.custodian || details.confirmed ? 'end_user' : 'location');
        el('delivery-confirmed').checked = details.confirmed === true;
        syncDestination();
        el('warranty-end').setCustomValidity('');
    }

    function deliveryDetails() {
        var details = Object.fromEntries(Object.entries(deliveryFields).map(function ([field, id]) {
            return [field, el(id).disabled ? null : (el(id).value.trim() || null)];
        }));
        details.confirmed = !el('delivery-confirmed').disabled && el('delivery-confirmed').checked;
        return details;
    }

    function validDelivery() {
        var start = el('warranty-start'), end = el('warranty-end');
        end.setCustomValidity(start.value && end.value && end.value < start.value ? copy.delivery_dates_error : '');
        return officeInput.reportValidity() && end.reportValidity() && el('condition').reportValidity() && el('custodian').reportValidity();
    }
    function focusScanner() { scannerInput.focus({preventScroll: !active()}); }
    function active() { return items.find(function (item) { return item.id === activeId && item.stage === 'pending'; }); }
    function message(text, failed) {
        el('message').textContent = text; el('message').hidden = !text;
        el('message').className = 'alert alert-' + (failed ? 'danger' : 'info');
        el('message').setAttribute('role', failed ? 'alert' : 'status');
    }
    var batchFields = {
        company_id: 'company', status_id: 'status', location_id: 'office', order_number: 'order', condition: 'condition',
        model_id: 'model'
    };
    function batchSettings() {
        return Object.fromEntries(Object.entries(batchFields).map(function ([field, id]) {
            return [field, el(id).value.trim() || null];
        }));
    }
    function draft() { return {version: 2, request_key: key, ...batchSettings(), delivery: deliveryDetails(), items: items}; }

    el('destination').addEventListener('change', syncDestination);
    var orderDetails = root.querySelector('.intake-order-details');
    orderDetails.addEventListener('invalid', function () { orderDetails.open = true; }, true);
    orderInput.addEventListener('input', function () {
        if (Array.from(el('order-options').options).some(function (option) { return option.value === orderInput.value.trim(); })) {
            loadOrder();
        } else {
            lookupKey = null;
            lookupVersion++;
            setOrderModels([]);
            orderFeedback('');
            orderInput.setCustomValidity('');
        }
    });
    orderInput.addEventListener('change', function () { loadOrder(); });
    el('company').addEventListener('change', function () { loadOrder(); });
    modelInput.addEventListener('change', renderOrderDetails);
    el('settings-toggle').addEventListener('click', async function () {
        var fields = el('settings-fields');
        if (!fields.disabled) await loadOrder(modelInput.value);
        if (!fields.disabled && !Array.from(fields.elements).every(function (field) { return field.reportValidity(); })) return;
        fields.disabled = !fields.disabled;
        this.textContent = fields.disabled ? copy.change_settings : copy.apply_settings;
        if (fields.disabled) focusScanner();
        else el('order').focus();
    });
    function dirty() { return !!el('barcode').value.trim() || (items.length > 0 && JSON.stringify(draft()) !== savedSnapshot); }
    function sync() {
        el('session-actions').hidden = items.length === 0;
        root.querySelectorAll('.receive-save-batch').forEach(function (button) { button.disabled = busy || pending > 0 || !items.length; button.textContent = copy.complete_receiving; });
        root.querySelectorAll('[data-item-action], #receive-manual-open, #receive-pending-log select, #receive-pending-log input:not(#receive-barcode)').forEach(function (node) { node.disabled = busy || pending > 0; });
        var count = items.filter(function (item) { return item.stage === 'received'; }).length;
        var expected = el('expected').validity.valid ? Number(el('expected').value) : 0;
        el('count').textContent = expected ? replace(copy.receive_progress, {count: count, expected: expected}) : replace(copy.received_count, {count: count});
        el('remaining').hidden = !expected;
        el('remaining').textContent = replace(count > expected ? copy.receive_extra : copy.receive_remaining, {count: Math.abs(expected - count)});
        el('undo').hidden = !count;
        el('undo').disabled = busy || pending > 0;

        var next = active();
        var prompt = next ? copy.tag_prompt : copy.original_prompt;
        if (el('scan-label').textContent !== prompt) el('scan-label').textContent = prompt;
        scannerInput.placeholder = next ? copy.tag_scan_placeholder : copy.serial_placeholder;
        el('tag-target').hidden = !next;
        el('tag-target').textContent = next ? replace(copy.tag_target, {barcode: next.serial}) : '';
        el('manual-open').hidden = !next;
        el('add-code').textContent = next ? copy.apply_tag : copy.add_serial;
        el('add-code').disabled = busy || pending > 0 || !scannerInput.value.trim();
        if (next) {
            el('step-serial').removeAttribute('aria-current');
            el('step-tag').setAttribute('aria-current', 'step');
        } else {
            el('step-tag').removeAttribute('aria-current');
            el('step-serial').setAttribute('aria-current', 'step');
        }
    }
    function button(cell, item, action, label, danger) {
        var node = document.createElement('button'); node.type = 'button'; node.className = 'btn btn-' + (danger ? 'danger' : 'default') + ' btn-sm';
        node.dataset.itemAction = action; node.dataset.id = item.id; node.textContent = label;
        node.setAttribute('aria-label', label + ': ' + item.serial); cell.appendChild(node);
    }
    function draw() {
        if (!active()) activeId = (items.find(function (item) { return item.stage === 'pending'; }) || {}).id || null;
        el('log').replaceChildren(); el('pending-log').replaceChildren();
        items.forEach(function (item, index) {
            var waiting = item.stage === 'pending', row = document.createElement('tr'); row.dataset.index = index; row.dataset.id = item.id;
            if (waiting && item.id === activeId) row.className = 'intake-active-item';
            var cell = document.createElement('th'); cell.scope = 'row'; cell.textContent = item.serial; row.appendChild(cell);
            if (waiting) {
                cell.textContent = '';
                var serialInput = document.createElement('input'); serialInput.className = 'form-control'; serialInput.maxLength = 255;
                serialInput.value = item.serial; serialInput.dataset.field = 'serial'; serialInput.setAttribute('aria-label', copy.barcode + ': ' + item.serial); cell.appendChild(serialInput);
                if (item.asset_tag) { var hint = document.createElement('small'); hint.className = 'help-block'; hint.textContent = copy.tag_label + ': ' + item.asset_tag + '. ' + copy.replace_tag; cell.appendChild(hint); }
                var actions = row.insertCell();
                if (item.id !== activeId) button(actions, item, 'select', copy.select_tag);
                if (item.asset_tag) button(actions, item, 'complete', copy.update_received);
                button(actions, item, 'remove', copy.receive_remove_item, true);
                el('pending-log').appendChild(row);
            } else {
                row.insertCell().textContent = item.asset_tag;
                var delivery = item.delivery || {};
                row.insertCell().textContent = delivery.invoice_number || '—';
                row.insertCell().textContent = delivery.delivery_date || '—';
                row.insertCell().textContent = [delivery.warranty_start, delivery.warranty_end].some(Boolean)
                    ? (delivery.warranty_start || '—') + ' → ' + (delivery.warranty_end || '—') : '—';
                row.insertCell().textContent = conditions[delivery.condition] || '—';
                var locationName = officeInput.value ? officeInput.selectedOptions[0].textContent : '';
                row.insertCell().textContent = [locationName, delivery.custodian].filter(Boolean).join(' · ') || '—';
                var result = row.insertCell(), badge = document.createElement('span');
                badge.className = 'intake-result';
                badge.textContent = copy.tagged_status;
                result.appendChild(badge);
                button(result, item, 'review', copy.review);
                el('log').appendChild(row);
            }
        });
        var waiting = items.filter(function (item) { return item.stage === 'pending'; }).length;
        el('pending-results').hidden = !waiting;
        el('empty').hidden = items.length > waiting;
        sync();
    }
    function barcodeError(barcode, target) {
        if (!barcode) return copy.empty_barcode;
        if (barcode.length > 255 || /[\u0000-\u001f\u007f]/.test(barcode)) return copy.invalid_barcode;
        if (target && target.serial.toLowerCase() === barcode.toLowerCase()) return copy.same_barcode;
        if (items.some(function (item) { return item.serial.toLowerCase() === barcode.toLowerCase() || (item.id !== (target || {}).id && item.asset_tag.toLowerCase() === barcode.toLowerCase()); })) return replace(copy.duplicate, {barcode: barcode});
        return '';
    }
    function scanFailure(error, manual) {
        epoch++; message(error, true); scannerInput.setAttribute('aria-invalid', 'true');
        if (manual) { el('manual-error').textContent = error; el('manual-error').hidden = false; el('manual-barcode').setAttribute('aria-invalid', 'true'); el('manual-barcode').focus(); }
        else if (!document.querySelector('.modal.in')) focusScanner();
    }
    function tagItem(item, tag) {
        item.asset_tag = tag;
        item.stage = 'received';
        item.delivery = deliveryDetails();
        items.push(...items.splice(items.indexOf(item), 1));
        activeId = null;
    }

    function addBarcode(raw, queueSerial = false) {
        if (busy) return Promise.resolve(false);
        var barcode = raw.trim(), queuedEpoch = epoch;
        if (!queueSerial) scannerInput.value = '';
        pending++; sync();
        var task = scanQueue.then(async function () {
            if (queuedEpoch !== epoch) return false;
            var target = queueSerial ? null : active(), error = barcodeError(barcode, target);
            if (!target && items.length >= 200) error = copy.receive_batch_limit;
            if (error) { scanFailure(error, queueSerial); return false; }
            message(copy.checking, false);
            try {
                var response = await fetch(root.dataset.check, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content}, body: JSON.stringify({barcode: barcode})});
                var result = await response.json();
                if (!response.ok || result.status !== 'success' || typeof result.payload.available !== 'boolean') throw new Error('check');
                if (!result.payload.available) { scanFailure(target ? copy.tag_unavailable : copy.serial_received, queueSerial); return false; }
                if (target) {
                    if (!validDelivery()) { epoch++; message('', false); return false; }
                    tagItem(target, barcode);
                    message(replace(copy.tagged, {barcode: barcode}), false);
                } else {
                    var item = {id: crypto.randomUUID(), serial: barcode, asset_tag: '', model_id: null, stage: 'pending'};
                    items.push(item);
                    if (!queueSerial) activeId = item.id;
                    message(replace(queueSerial ? copy.manual_added : copy.added, {barcode: barcode}), false);
                }
                scannerInput.removeAttribute('aria-invalid'); draw();
                if (!queueSerial && !document.querySelector('.modal.in')) focusScanner();
                return true;
            } catch (error) { scanFailure(copy.check_failed, queueSerial); return false; }
        });
        scanQueue = task.finally(function () { pending--; sync(); }); return scanQueue;
    }
    async function submitEntry() {
        var raw = scannerInput.value;
        if (busy || !raw.trim()) return;
        var revision = ++entryRevision;
        var restoreOnFailure = pending === 0;
        if (!await addBarcode(raw) && restoreOnFailure && revision === entryRevision && !scannerInput.value) {
            scannerInput.value = raw;
            sync();
        }
    }
    function entryIsClear() {
        if (!scannerInput.value.trim()) return true;
        message(copy.finish_entry, true);
        focusScanner();
        return false;
    }
    el('add-code').addEventListener('click', submitEntry);
    scannerInput.addEventListener('keydown', function (event) {
        if ((event.key === 'Enter' || event.key === 'Tab') && this.value.trim()) { event.preventDefault(); submitEntry(); }
    });
    scannerInput.addEventListener('input', function () {
        entryRevision++;
        scannerInput.removeAttribute('aria-invalid');
        sync();
    });
    scannerInput.addEventListener('paste', function (event) {
        var text = event.clipboardData && event.clipboardData.getData('text'); if (!text) return;
        var lines = text.split(/\r?\n/).filter(function (line) { return line.trim(); });
        if (lines.length < 2) return;
        event.preventDefault();
        if (!entryIsClear()) return;
        entryRevision++;
        lines.forEach(function (line) { addBarcode(line); });
    });
    el('barcode').addEventListener('focus', function () { root.classList.add('is-scanning'); });
    el('barcode').addEventListener('blur', function () { root.classList.remove('is-scanning'); });
    el('resume').addEventListener('click', function () { if (!busy) focusScanner(); });
    async function updatePendingField(event) {
        if (busy || pending || !event.target.dataset.field) return;
        var input = event.target, item = items.find(function (item) { return item.id === input.closest('tr').dataset.id; });
        var barcode = input.value.trim();
        if (barcode === item.serial) return;
        var error = !barcode || barcode.length > 255 || /[\u0000-\u001f\u007f]/.test(barcode) ? copy.invalid_barcode : '';
        if (!error && items.some(function (other) { return (other.id !== item.id && other.serial.toLowerCase() === barcode.toLowerCase()) || other.asset_tag.toLowerCase() === barcode.toLowerCase(); })) error = replace(copy.duplicate, {barcode: barcode});
        if (error) { input.value = item.serial; message(error, true); return; }
        setBusy(true);
        try {
            var response = await fetch(root.dataset.check, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content}, body: JSON.stringify({barcode: barcode})});
            var result = await response.json();
            if (!response.ok || result.status !== 'success' || typeof result.payload.available !== 'boolean') throw new Error('check');
            if (!result.payload.available) { input.value = item.serial; message(replace(copy.exists, {barcode: barcode}), true); }
            else { item.serial = barcode; message('', false); }
        } catch (error) { input.value = item.serial; message(copy.check_failed, true); }
        setBusy(false); draw(); focusScanner();
    }
    el('pending-log').addEventListener('change', updatePendingField);
    el('pending-log').addEventListener('focusout', function (event) {
        if (event.target.dataset.field === 'serial') updatePendingField(event);
    });
    function itemAction(event) {
        var node = event.target.closest('[data-item-action]'); if (!node || busy || pending || !entryIsClear()) return;
        var item = items.find(function (item) { return item.id === node.dataset.id; }); if (!item) return;
        if (node.dataset.itemAction === 'remove') items.splice(items.indexOf(item), 1);
        else if (node.dataset.itemAction === 'complete') {
            if (!validDelivery()) return;
            tagItem(item, item.asset_tag);
        }
        else {
            if (item.delivery) restoreDelivery(item.delivery);
            item.stage = 'pending';
            activeId = item.id;
        }
        draw(); message('', false); focusScanner();
    }
    officeInput.addEventListener('change', function () { syncOfficeDetails(); draw(); });
    ['warranty-start', 'warranty-end'].forEach(function (id) {
        el(id).addEventListener('input', function () { el('warranty-end').setCustomValidity(''); });
    });
    el('undo').addEventListener('click', function () {
        var last = items.slice().reverse().find(function (item) { return item.stage === 'received'; });
        if (!last || busy || pending || !entryIsClear()) return;
        if (last.delivery) restoreDelivery(last.delivery);
        last.stage = 'pending'; last.asset_tag = ''; activeId = last.id;
        draw(); message(copy.undo_help, false); focusScanner();
    });
    el('pending-log').addEventListener('click', itemAction); el('log').addEventListener('click', itemAction);
    el('manual-open').addEventListener('click', function () {
        if (busy || pending || !entryIsClear()) return;
        el('manual-form').reset(); el('manual-error').hidden = true; el('manual-barcode').removeAttribute('aria-invalid');
        $('#receive-manual-modal').modal('show');
    });
    $('#receive-manual-modal').on('shown.bs.modal', function () { el('manual-barcode').focus(); }).on('hidden.bs.modal', function () { focusScanner(); });
    el('manual-form').addEventListener('submit', async function (event) {
        event.preventDefault(); if (pending) return;
        if (await addBarcode(el('manual-barcode').value, true)) $('#receive-manual-modal').modal('hide');
    });
    function setBusy(state) {
        busy = state; root.setAttribute('aria-busy', String(state));
        if (state) controls = Array.from(root.querySelectorAll('input,select,textarea,button')).map(function (node) { var original = {node: node, disabled: node.disabled}; node.disabled = true; return original; });
        else controls.forEach(function (original) { original.node.disabled = original.disabled; });
        sync();
    }
    function rowError(index, field, text) {
        var row = el('log').querySelector('[data-index="' + index + '"]'); if (!row) return;
        row.classList.add('has-error');
        var input = row.querySelector('[data-field="' + field + '"]'); if (input) input.setAttribute('aria-invalid', 'true');
        var note = document.createElement('p'); note.id = 'receive-row-error-' + index + '-' + field; note.className = 'receipt-row-error text-danger'; note.textContent = text; row.lastElementChild.appendChild(note);
        if (input) input.setAttribute('aria-describedby', note.id);
    }
    async function capturePending() { await scanQueue; return entryIsClear(); }
    el('intake-form').addEventListener('keydown', function (event) { if (event.key === 'Enter' && event.target.tagName === 'INPUT') event.preventDefault(); });
    el('intake-form').addEventListener('submit', async function (event) {
        event.preventDefault(); if (busy || !await capturePending() || !items.length) return;
        if (items.some(function (item) { return item.stage !== 'received'; })) { message(copy.unfinished, true); focusScanner(); return; }
        if (!el('status').value) { message(copy.missing_status, true); return; }
        await loadOrder(modelInput.value);
        if (busy || !this.reportValidity()) return;
        var body = {intake_mode: 'two_scan', derive_order_details: true, request_key: key, ...batchSettings(),
            items: items.map(function (item) { return {serial: item.serial, asset_tag: item.asset_tag, model_id: item.model_id, delivery: item.delivery}; })};
        setBusy(true); message(copy.saving, false);
        try {
            var response = await fetch(root.dataset.store, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content}, body: JSON.stringify(body)});
            var result = await response.json();
            if (!response.ok || result.status !== 'success') {
                var fields = result.errors || result.messages;
                if (fields && typeof fields === 'object') {
                    message(Object.values(fields).flat().join(' '), true);
                    Object.keys(fields).forEach(function (path) {
                        var match = path.match(/^items\.(\d+)\.(\w+)/);
                        if (match) rowError(Number(match[1]), match[2], [].concat(fields[path]).join(' '));
                        else if (path === 'company_id') el('company').setAttribute('aria-invalid', 'true');
                    });
                } else message(typeof fields === 'string' ? fields : result.message || copy.receive_error, true);
                setBusy(false); return;
            }
            leaving = true; items = []; window.location.assign(result.payload.history_url);
        } catch (error) { message(copy.retry, true); setBusy(false); }
    });
    el('cancel').addEventListener('click', function (event) {
        if (busy || pending) { event.preventDefault(); return; }
        if (items.length || el('barcode').value.trim() || savedSnapshot) { event.preventDefault(); $('#receive-discard-modal').modal('show'); }
    });
    el('discard').addEventListener('click', function () {
        leaving = true; window.location.assign(root.dataset.return);
    });
    window.addEventListener('beforeunload', function (event) {
        if (!leaving && (pending > 0 || dirty() || (savedSnapshot && !items.length))) { event.preventDefault(); event.returnValue = ''; }
    });
    try {
        var restored = JSON.parse(root.dataset.savedDraft || 'null');
        if (restored) {
            if (![1, 2].includes(restored.version) || !Array.isArray(restored.items) || restored.items.length > 200 || !/^[0-9a-f-]{36}$/i.test(restored.request_key) || restored.items.some(function (item) { return !item || typeof item.asset_tag !== 'string' || item.asset_tag.length > 255 || (item.model_id !== null && !Number.isInteger(item.model_id)); })) throw new Error('draft');
            key = restored.request_key; items = restored.items.map(function (item) {
                if (restored.version === 1) return {id: crypto.randomUUID(), serial: item.asset_tag, asset_tag: '', model_id: item.model_id, stage: 'pending'};
                if (typeof item.serial !== 'string' || !item.serial || item.serial.length > 255 || !['pending', 'received'].includes(item.stage) || (item.stage === 'received' && !item.asset_tag)) throw new Error('draft');
                return {id: crypto.randomUUID(), serial: item.serial, asset_tag: item.asset_tag, model_id: item.model_id, stage: item.stage, delivery: item.delivery || undefined};
            });
            Object.entries(batchFields).forEach(function ([field, id]) {
                if (id !== 'model' && Object.prototype.hasOwnProperty.call(restored, field)) {
                    el(id).value = restored[field] ?? '';
                }
            });
            if (restored.delivery) restoreDelivery(restored.delivery);
            items.forEach(function (item) { if (item.model_id && !modelIds.includes(item.model_id)) item.model_id = null; });
            loadOrder(restored.model_id).then(function () { savedSnapshot = JSON.stringify(draft()); });
            message(restored.version === 1 ? copy.legacy_restored : copy.draft_restored, false);
        }
    } catch (error) { message(copy.draft_corrupt, true); }
    syncOfficeDetails();
    draw(); focusScanner();
})();
