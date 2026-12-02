(function () {
    'use strict';
    var root = document.getElementById('dashboard-activity');
    if (!root) return;
    var copy = JSON.parse(root.dataset.copy), types = JSON.parse(root.dataset.recordTypes), body = root.querySelector('tbody');
    var search = document.getElementById('dashboard-activity-search');
    var refresh = document.getElementById('dashboard-activity-refresh');
    var retry = document.getElementById('dashboard-activity-retry');
    var message = document.getElementById('dashboard-activity-message');
    var locale = document.documentElement.lang || 'en';
    var number = new Intl.NumberFormat(locale);
    var dateFormat = new Intl.DateTimeFormat(locale, {weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC'});
    var timeFormat = new Intl.DateTimeFormat(locale, {hour: 'numeric', minute: '2-digit', timeZone: 'UTC'});
    var request = null, sequence = 0, debounce;
    var destinations = {asset: 'hardware', accessory: 'accessories', component: 'components', consumable: 'consumables', license: 'licenses', user: 'users', location: 'locations', maintenance: 'maintenances', model: 'models', supplier: 'suppliers', department: 'departments', company: 'companies'};
    var recordIcons = {
        asset: 'fa-solid fa-barcode', accessory: 'fa-regular fa-keyboard', component: 'fa-regular fa-hard-drive',
        consumable: 'fa-solid fa-droplet', license: 'fa-regular fa-floppy-disk', user: 'fa-solid fa-user',
        location: 'fa-solid fa-location-dot', maintenance: 'fa-solid fa-screwdriver-wrench', model: 'fa-solid fa-boxes-stacked',
        supplier: 'fa-solid fa-store', department: 'fa-solid fa-building-user', company: 'fa-regular fa-building'
    };
    function icon(classes) {
        var element = document.createElement('i');
        element.className = classes + ' fa-fw';
        element.setAttribute('aria-hidden', 'true');
        return element;
    }
    function plain(value) {
        var parsed = new DOMParser().parseFromString(String(value || ''), 'text/html');
        parsed.querySelectorAll('br').forEach(function (br) { br.replaceWith('\n'); });
        return (parsed.body.textContent || '').trim();
    }
    function record(value, type, fallback) {
        var destination = value && destinations[type || value.type];
        var canLink = destination && value.viewable === true && Number.isInteger(value.id) && value.id > 0;
        var element = document.createElement(canLink ? 'a' : 'span');
        element.textContent = plain(value && value.name) || fallback;
        if (canLink) element.href = root.dataset.baseUrl + '/' + destination + '/' + value.id;
        return element;
    }
    function typedRecord(value) {
        var recordNode = record(value, null, copy.activity_unknown_item);
        var type = types[value && value.type];
        if (!type) return recordNode;
        var recordIcon = recordIcons[value.type];
        var typeName = document.createElement('span');
        typeName.className = 'sr-only';
        typeName.textContent = type + ': ';
        recordNode.prepend(typeName);
        if (recordIcon) recordNode.prepend(icon(recordIcon));
        return recordNode;
    }

    function eventRow(row) {
        var item = document.createElement('tr');
        var time = document.createElement('time');
        time.className = 'activity-event-time';
        time.textContent = row.created_at?.formatted || copy.activity_not_recorded;
        if (row.created_at?.datetime) {
            var recordedTime = row.created_at.datetime.replace(' ', 'T');
            // The API supplies wall time without an offset. Format it without shifting the recorded hour.
            var timestamp = new Date(recordedTime + 'Z');
            if (!Number.isNaN(timestamp.getTime())) {
                time.dateTime = recordedTime;
                var clock = document.createElement('span');
                clock.textContent = timeFormat.format(timestamp);
                time.replaceChildren(dateFormat.format(timestamp), clock);
            }
        }
        item.insertCell().append(time);
        item.insertCell().append(record(row.admin, 'user', copy.activity_unknown_actor));

        var action = document.createElement('span');
        action.className = 'activity-event-action';
        action.textContent = plain(row.action_type);
        item.insertCell().append(action);

        var subject = item.insertCell();
        subject.className = 'activity-event-item';
        subject.append(typedRecord(row.item));
        var note = plain(row.note);
        if (note) {
            var notes = document.createElement('p');
            notes.className = 'activity-event-note';
            notes.textContent = copy.activity_note + ': ' + note;
            subject.append(notes);
        }
        var target = item.insertCell();
        if (row.target) target.append(typedRecord(row.target));
        else {
            target.className = 'activity-event-empty-target';
            target.textContent = copy.activity_not_recorded;
        }
        return item;
    }
    async function load() {
        if (request) request.abort();
        request = new AbortController(); var current = ++sequence;
        root.setAttribute('aria-busy', 'true'); refresh.disabled = true; retry.hidden = true;
        message.textContent = copy.activity_loading;
        var url = new URL(root.dataset.url, location.href);
        url.searchParams.set('limit', '5');
        if (search.value.trim()) url.searchParams.set('search', search.value.trim());
        try {
            var response = await fetch(url, {signal: request.signal, credentials: 'same-origin', headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content}});
            if (!response.ok) throw new Error();
            var data = await response.json();
            if (!Array.isArray(data.rows) || !Number.isFinite(Number(data.total))) throw new Error();
            if (current !== sequence) return;
            body.replaceChildren(...data.rows.map(eventRow));
            var shown = data.rows.length;
            message.textContent = shown ? copy.activity_count.replace(':shown', number.format(shown)).replace(':total', number.format(data.total)) : (search.value.trim() ? copy.activity_search_empty : copy.activity_empty);
        } catch (error) {
            if (error.name === 'AbortError' || current !== sequence) return;
            message.textContent = copy.activity_error; retry.hidden = false;
        } finally {
            if (current === sequence) { root.removeAttribute('aria-busy'); refresh.disabled = false; }
        }
    }
    search.addEventListener('input', function () { clearTimeout(debounce); if (request) request.abort(); ++sequence; debounce = setTimeout(load, 300); });
    refresh.addEventListener('click', function () { clearTimeout(debounce); load(); });
    retry.addEventListener('click', load);
    load();
})();
