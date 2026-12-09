/* Bulk Checkin uses a draft only. The server revalidates every allocation at confirmation. */
(function () {
    'use strict';
    const configNode = document.getElementById('bci-config');
    if (!configNode) return;
    const c = JSON.parse(configNode.textContent);
    const t = c.labels;
    const byId = id => document.getElementById(id);
    const items = new Map();
    const rejects = [];
    let busy = false;
    let pending = null;
    const el = (tag, text, cls) => {
        const node = document.createElement(tag);
        if (text !== undefined && text !== null) node.textContent = String(text);
        if (cls) node.className = cls;
        return node;
    };
    const key = item => item.type + ':' + item.id;
    const selected = () => Array.from(items.values()).filter(item => item.selected);
    function select(options, value, onChange, blank) {
        const node = el('select', null, 'form-control');
        node.appendChild(new Option(blank || t.select, ''));
        options.forEach(option => node.appendChild(new Option(option.name, option.id)));
        node.value = value == null ? '' : String(value);
        node.addEventListener('change', () => onChange(node.value));
        return node;
    }
    function field(label, control) {
        const wrap = el('label', null, 'bci-field');
        wrap.appendChild(el('span', label));
        wrap.appendChild(control);
        return wrap;
    }
    function descendants(officeId) {
        const ids = new Set([Number(officeId)]);
        let found = true;
        while (found) {
            found = false;
            c.locations.forEach(location => {
                if (ids.has(Number(location.parent_id)) && !ids.has(Number(location.id))) {
                    ids.add(Number(location.id)); found = true;
                }
            });
        }
        return c.locations.filter(location => ids.has(Number(location.id)) && Number(location.id) !== Number(officeId));
    }
    const office = byId('bci-office');
    office.appendChild(new Option(t.select, ''));
    c.locations.forEach(location => office.appendChild(new Option(location.name, location.id)));
    office.value = c.officeId || '';
    function updateRooms() {
        const room = byId('bci-room');
        const prior = room.value;
        room.replaceChildren(new Option(t.optional, ''));
        descendants(office.value).forEach(location => room.appendChild(new Option(location.name, location.id)));
        room.value = Array.from(room.options).some(option => option.value === prior) ? prior : '';
    }
    office.addEventListener('change', () => {
        updateRooms();
        items.forEach(item => { item.room_id = null; });
        render();
    });
    byId('bci-room').addEventListener('change', () => render());
    updateRooms();
    async function post(url, data) {
        const response = await fetch(url, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': c.csrf },
            body: JSON.stringify(data)
        });
        let body;
        try { body = await response.json(); } catch (_) { throw new Error(t.scan_failed); }
        if (!response.ok || body.status === 'error') {
            const messages = body.errors ? Object.values(body.errors).flat() : (typeof body.messages === 'object' && body.messages ? Object.values(body.messages).flat() : []);
            const error = new Error(messages.join(' ') || body.message || (typeof body.messages === 'string' ? body.messages : '') || t.scan_failed);
            error.status = body.status === 'error' && response.ok ? 422 : response.status;
            throw error;
        }
        return body;
    }
    function feedback(message, bad) {
        byId('bci-feedback').replaceChildren(el('div', message, 'alert ' + (bad ? 'alert-danger' : 'alert-success')));
    }
    function controls() {
        byId('bulk-checkin').querySelectorAll('input, select, textarea, button').forEach(node => { node.disabled = busy || !!pending; });
        const submit = byId('bci-finalize');
        submit.disabled = busy || (!pending && (!selected().length || !office.value));
        submit.textContent = busy ? t.busy : (pending ? t.retry : t.confirm);
    }
    function add(item, isSelected) {
        const existing = items.get(key(item));
        if (existing && existing.token === item.token) {
            if (isSelected) existing.selected = true;
            return;
        }
        item.selected = isSelected;
        item.note = '';
        item.room_id = null;
        if (item.statuses.length === 1) item.status_id = item.statuses[0].id;
        items.set(key(item), item);
    }
    async function scan(tags) {
        if (busy || pending) return;
        busy = true; controls();
        for (const tag of tags) {
            try { add((await post(c.scan, { tag })).item, true); }
            catch (error) { rejects.push(tag + ': ' + error.message); }
        }
        busy = false;
        render();
        byId('bci-tags').focus();
    }
    byId('bci-scan-form').addEventListener('submit', async event => {
        event.preventDefault();
        const input = byId('bci-tags');
        const tags = [...new Set(input.value.split(/[\s,]+/).filter(Boolean))];
        input.value = '';
        await scan(tags);
    });
    byId('bci-tags').addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            byId('bci-scan-form').requestSubmit();
        }
    });
    const personForm = byId('bci-person-form');
    if (personForm) personForm.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy || pending) return;
        busy = true; controls();
        try {
            const result = await post(c.person, { identifier: byId('bci-person').value.trim() });
            result.items.forEach(item => add(item, false));
            feedback(result.items.length ? t.person_hint : t.nothing_held, false);
        } catch (error) { feedback(error.message, true); }
        busy = false; render();
    });
    function assetCard(item) {
        const card = el('div', null, 'bci-item' + (item.selected ? ' selected' : ''));
        const toggle = el('input'); toggle.type = 'checkbox'; toggle.checked = item.selected;
        toggle.addEventListener('change', () => { item.selected = toggle.checked; render(); });
        const heading = el('label'); heading.append(toggle, document.createTextNode(' ' + item.name));
        card.appendChild(heading);
        if (item.issued_at || item.due_at) card.appendChild(el('div', [item.issued_at ? t.issued + ': ' + item.issued_at : '', item.due_at ? t.due + ': ' + item.due_at : ''].filter(Boolean).join(' · '), 'bci-muted'));
        if (item.project_owned) card.appendChild(el('div', item.project_return_status ? t.project_return.replace(':status', item.project_return_status) : t.no_status, item.project_return_status ? 'bci-project' : 'text-danger'));
        if (item.selected) {
            const fields = el('div', null, 'bci-fields');
            const condition = select(c.conditions, item.condition, value => { item.condition = value; });
            condition.required = c.conditionRequired;
            fields.appendChild(field(t.condition, condition));
            if (!item.project_owned) {
                const status = select(item.statuses, item.status_id, value => { item.status_id = value; });
                status.required = true;
                fields.appendChild(field(t.status, status));
                if (!item.statuses.length) card.appendChild(el('p', t.no_status, 'text-danger'));
            }
            fields.appendChild(field(t.room, select(descendants(office.value), item.room_id, value => { item.room_id = value || null; }, t.optional)));
            const note = el('input', null, 'form-control'); note.type = 'text'; note.value = item.note; note.maxLength = 2000;
            note.addEventListener('input', () => { item.note = note.value; });
            fields.appendChild(field(t.note, note));
            card.appendChild(fields);
            card.appendChild(el('p', c.conditionHint, 'bci-muted'));
        }
        if (item.error) card.appendChild(el('p', item.error, 'text-danger'));
        return card;
    }
    function stockCard(group) {
        const first = group[0];
        const projectHolding = first.type === 'project_accessory';
        const available = projectHolding ? first.quantity_available : group.length;
        const card = el('div', null, 'bci-item');
        card.appendChild(el('strong', first.name + ' · ' + t[first.type]));
        if (projectHolding) card.appendChild(el('p', (first.project_name || '') + ' · ' + t.project_stock_return, 'bci-project'));
        const fields = el('div', null, 'bci-fields');
        const qty = el('input', null, 'form-control');
        qty.type = 'number'; qty.min = '0'; qty.max = String(available); qty.step = '1'; qty.value = String(projectHolding ? first.return_qty : group.filter(item => item.selected).length);
        qty.addEventListener('change', () => {
            const number = Math.min(available, Math.max(0, Math.floor(Number(qty.value) || 0)));
            if (projectHolding) { first.return_qty = number; first.selected = number > 0; }
            else group.forEach((item, index) => { item.selected = index < number; });
            render();
        });
        fields.appendChild(field(t.quantity + ' / ' + available, qty));
        if (projectHolding && first.selected) {
            const condition = select(c.conditions, first.condition, value => { first.condition = value; });
            condition.required = c.conditionRequired;
            fields.appendChild(field(t.condition, condition));
            card.appendChild(el('p', c.conditionHint, 'bci-muted'));
        }
        if (first.type === 'accessory' || projectHolding) {
            fields.appendChild(field(t.room, select(descendants(office.value), first.room_id, value => { group.forEach(item => { item.room_id = value || null; }); }, t.optional)));
        }
        const note = el('input', null, 'form-control'); note.type = 'text'; note.maxLength = 2000; note.value = first.note;
        note.addEventListener('input', () => group.forEach(item => { item.note = note.value; }));
        fields.appendChild(field(t.note, note));
        card.appendChild(fields);
        group.filter(item => item.error).forEach(item => card.appendChild(el('p', item.error, 'text-danger')));
        return card;
    }
    function render() {
        const container = byId('bci-items'); container.replaceChildren();
        const people = new Map();
        items.forEach(item => { if (!people.has(item.user_id)) people.set(item.user_id, []); people.get(item.user_id).push(item); });
        people.forEach(holdings => {
            const card = el('section', null, 'bci-card');
            card.appendChild(el('h2', t.holdings + ' ' + holdings[0].person));
            card.appendChild(el('p', t.stays, 'bci-muted'));
            const stocks = new Map();
            holdings.forEach(item => {
                if (item.type === 'asset') card.appendChild(assetCard(item));
                else {
                    const groupKey = item.type === 'accessory' ? 'accessory:' + item.product_id : key(item);
                    if (!stocks.has(groupKey)) stocks.set(groupKey, []);
                    stocks.get(groupKey).push(item);
                }
            });
            stocks.forEach(group => card.appendChild(stockCard(group)));
            container.appendChild(card);
        });
        if (!items.size) container.appendChild(el('p', t.empty, 'bci-muted'));
        const summary = byId('bci-summary'); summary.replaceChildren();
        const officeName = c.locations.find(location => String(location.id) === office.value);
        summary.appendChild(el('strong', officeName ? officeName.name : t.select));
        const roomName = c.locations.find(location => String(location.id) === byId('bci-room').value);
        if (roomName) summary.appendChild(el('p', t.room + ': ' + roomName.name));
        summary.appendChild(el('hr'));
        ['asset', 'accessory', 'license'].forEach((type, index) => {
            const count = selected().filter(item => item.type === type || (type === 'accessory' && item.type === 'project_accessory'))
                .reduce((total, item) => total + (item.type === 'project_accessory' ? item.return_qty : 1), 0);
            summary.appendChild(el('p', [t.assets, t.accessories, t.licenses][index] + ': ' + count));
        });
        summary.appendChild(el('p', t.lookup_rejected + ': ' + rejects.length));
        const errors = byId('bci-errors'); errors.replaceChildren();
        rejects.forEach(message => errors.appendChild(el('div', message, 'alert alert-warning')));
        controls();
    }
    function showResults(result) {
        const area = byId('bci-result'); area.replaceChildren();
        const card = el('section', null, 'bci-card');
        card.appendChild(el('h2', t.results));
        card.appendChild(el('p', t.completed.replace(':count', result.succeeded), 'text-success'));
        result.items.forEach(row => {
            const item = items.get(row.type + ':' + row.id);
            if (row.ok) items.delete(row.type + ':' + row.id);
            else if (item) item.error = row.message;
            if (!row.ok) card.appendChild(el('p', (item ? item.name + ': ' : '') + row.message, 'text-danger'));
        });
        result.receipts.forEach(receipt => {
            const details = receipt.details;
            card.appendChild(el('h3', details.person));
            card.appendChild(el('p', details.received_at + ' · ' + t.received_by + ': ' + details.official));
            details.items.forEach(item => card.appendChild(el('p', [(item.quantity || 1) + ' × ' + item.name, item.office, item.room, item.status, item.condition].filter(Boolean).join(' · '))));
            const status = receipt.delivery_status === 'failed' ? 'delivery_failed' : receipt.delivery_status;
            const delivery = el('p', t.delivery + ': ' + (t[status] || status));
            card.appendChild(delivery);
            if (['failed', 'missing_email'].includes(receipt.delivery_status)) {
                const retry = el('button', t.retry, 'btn btn-default'); retry.type = 'button';
                retry.addEventListener('click', async () => {
                    retry.disabled = true;
                    try {
                        const refreshed = await post(c.retryReceipt.replace('__ID__', receipt.id), {});
                        showResults(refreshed);
                    } catch (error) { feedback(error.message, true); retry.disabled = false; }
                });
                card.appendChild(retry);
            }
        });
        if (result.receipts.length) {
            const print = el('button', t.print, 'btn btn-default'); print.type = 'button'; print.addEventListener('click', () => window.print()); card.appendChild(print);
        }
        area.appendChild(card);
    }
    byId('bci-finalize').addEventListener('click', async () => {
        if (busy) return;
        if (!pending) {
            if (!office.reportValidity()) return;
            const invalid = Array.from(byId('bci-items').querySelectorAll('select[required], input[required]')).find(input => !input.reportValidity());
            if (invalid) return;
            const uuid = window.crypto.randomUUID();
            pending = { idempotency_key: uuid, office_id: Number(office.value), items: selected().map(item => ({
                type: item.type, id: item.id, user_id: item.user_id, token: item.token,
                qty: item.type === 'project_accessory' ? item.return_qty : 1,
                status_id: !item.project_owned && item.status_id ? Number(item.status_id) : null, condition: item.condition,
                room_id: item.room_id ? Number(item.room_id) : (byId('bci-room').value ? Number(byId('bci-room').value) : null), note: item.note
            })) };
        }
        busy = true; controls();
        try {
            const result = await post(c.finalize, pending);
            pending = null;
            const receiptUrl = new URL(window.location.href);
            receiptUrl.searchParams.set('batch', result.batch_id);
            window.history.replaceState(null, '', receiptUrl);
            showResults(result);
            feedback(t.completed.replace(':count', result.succeeded), false);
        } catch (error) {
            // A validation response occurs before processing. Unknown outcomes retain the exact request for retry.
            if (error.status === 422 || error.status === 403) pending = null;
            feedback(pending ? t.network : error.message, true);
        }
        busy = false; render();
    });
    byId('bci-clear').addEventListener('click', () => {
        if (!window.confirm(t.clear_confirm)) return;
        items.clear(); rejects.length = 0; byId('bci-feedback').replaceChildren(); render();
    });
    window.addEventListener('beforeunload', event => {
        if (selected().length || pending) { event.preventDefault(); event.returnValue = t.leave_warning; }
    });
    render();
    if (c.priorResult) showResults(c.priorResult);
    if (c.preselected.length) scan(c.preselected);
}());
