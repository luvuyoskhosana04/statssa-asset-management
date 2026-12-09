(function () {
    'use strict';

    const screen = document.getElementById('receiving-screen');
    if (!screen) return;

    const field = (name) => document.getElementById('receiving-' + name);
    const sample = screen.dataset.sample === '1';
    const copy = JSON.parse(screen.dataset.copy);
    const form = field('asset');
    const rows = field('rows');
    const serial = field('serial');
    const barcode = field('barcode');
    const model = field('model');
    const condition = field('condition');
    const notes = field('notes');
    const finish = field('finish');
    const confirm = field('confirm');
    const items = [];
    let busy = false;
    let navigating = false;

    function showError(message = '') {
        field('error').textContent = message;
        field('error').hidden = !message;
    }

    function resetInput() {
        [serial, barcode, condition, notes].forEach((input) => { input.value = ''; });
        serial.focus();
    }

    function setBusy(value) {
        busy = value;
        confirm.disabled = value || (!sample && !screen.dataset.status);
        finish.disabled = value;
        field('clear').disabled = value;
    }

    async function send(url, body) {
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify(body),
        });
        const data = await response.json();
        if (!response.ok || data.status !== 'success') {
            const message = data.messages || data.errors || data.message;
            throw new Error(typeof message === 'string' ? message : Object.values(message || {}).flat().join(' ') || copy.saveError);
        }
        return data;
    }

    function renderItem(item) {
        const row = rows.insertRow();
        row.dataset.tag = item.asset_tag;
        row.dataset.serial = item.serial;
        const tag = document.createElement('th');
        tag.scope = 'row';
        if (sample) {
            const check = document.createElement('span');
            check.className = 'receiving-check';
            check.setAttribute('aria-hidden', 'true');
            check.textContent = '✓ ';
            tag.append(check);
        }
        tag.append(item.asset_tag);
        row.append(tag);
        row.insertCell().textContent = item.serial;
        row.insertCell().textContent = item.condition_label;
        const count = rows.rows.length;
        const time = sample ? new Date(Date.UTC(2026, 10, 30, 14, 31 + 2 * (count - 1))) : new Date();
        row.insertCell().textContent = time.toLocaleTimeString(document.documentElement.lang || undefined, {
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
            ...(sample ? {timeZone: 'UTC'} : {}),
        });
        field('count').textContent = (count === 1 ? copy.one : copy.many).replace('{count}', count);
        if (field('empty')) field('empty').hidden = true;
        field('feedback').textContent = copy.added;
    }

    serial.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            barcode.focus();
        }
    });
    barcode.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            if (!condition.value) condition.focus();
            else form.requestSubmit(confirm);
        }
    });
    field('clear').addEventListener('click', () => {
        if (sample || screen.dataset.status) showError();
        if (!sample) model.value = '';
        resetInput();
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy || confirm.disabled) return;
        showError();
        serial.value = serial.value.trim();
        barcode.value = barcode.value.trim();
        if (!form.reportValidity()) return;
        if (items.length >= 200) {
            showError(copy.limit);
            return;
        }
        const codes = Array.from(rows.rows).flatMap((row) => [row.dataset.tag, row.dataset.serial]).map((code) => code.toLowerCase());
        const tag = barcode.value.toLowerCase();
        const serialNumber = serial.value.toLowerCase();
        if (tag === serialNumber || codes.includes(tag) || codes.includes(serialNumber)) {
            showError(copy.duplicate);
            return;
        }

        const item = {asset_tag: barcode.value, serial: serial.value, model_id: model.value, note: notes.value.trim(), delivery: {condition: condition.value}};
        const conditionLabel = condition.selectedOptions[0].textContent;
        setBusy(true);
        [model, serial, barcode, condition, notes].forEach((input) => { input.disabled = true; });
        try {
            if (!sample) {
                const checks = await Promise.all([item.serial, item.asset_tag].map((code) => send(screen.dataset.check, {barcode: code})));
                const duplicate = checks.find((check) => !check.payload.available);
                if (duplicate) {
                    showError(duplicate.messages || copy.duplicate);
                    return;
                }
            }
            items.push(item);
            renderItem({...item, condition_label: conditionLabel});
        } catch (error) {
            showError(error.message);
        } finally {
            [model, serial, barcode, condition, notes].forEach((input) => { input.disabled = false; });
            setBusy(false);
        }
        if (items.at(-1) === item) resetInput();
    });

    finish.addEventListener('click', async () => {
        if (busy || ((serial.value || barcode.value || notes.value) && !window.confirm(copy.discardInput))) return;
        if (items.length === 0) {
            navigating = true;
            window.location.assign(screen.dataset.history);
            return;
        }
        const location = field('location');
        if (!location.reportValidity()) return;
        showError();
        setBusy(true);
        try {
            const data = await send(screen.dataset.store, sample ? {
                location: location.value,
                asset_tags: Array.from(rows.rows, (row) => row.dataset.tag),
            } : {
                request_key: screen.dataset.request,
                intake_mode: 'two_scan',
                status_id: screen.dataset.status,
                location_id: location.value,
                order_number: field('order').value.trim(),
                condition: items[0].delivery.condition,
                items,
            });
            navigating = true;
            window.location.assign(data.payload.history_url);
        } catch (error) {
            showError(error.message);
            setBusy(false);
        }
    });

    window.addEventListener('beforeunload', (event) => {
        if (!sample && !navigating && (items.length || serial.value || barcode.value || notes.value)) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
})();
