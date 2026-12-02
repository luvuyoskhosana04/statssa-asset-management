(function () {
    'use strict';
    document.querySelectorAll('[data-project-time]').forEach(function (element) {
        var date = new Date(element.dateTime);
        if (!Number.isNaN(date.getTime())) element.textContent = new Intl.DateTimeFormat(document.documentElement.lang || 'en', {dateStyle: 'medium', timeStyle: 'short'}).format(date);
    });
    if (document.getElementById('project-issue-preview')) return;
    var worker = document.getElementById('issue-worker'), asset = document.getElementById('issue-asset');
    if (worker && asset) worker.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') { event.preventDefault(); asset.focus(); }
    });
    if (asset) asset.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') { event.preventDefault(); document.getElementById('issue-return').focus(); }
    });
})();

/* Display text is inserted through DOM nodes, never interpolated into markup. */
(function () {
    var table = document.getElementById('projectsListingTable');
    function text(tag, value, className) {
        var element = document.createElement(tag);
        element.textContent = value ?? '';
        if (className) element.className = className;
        return element;
    }
    function link(row, label, cls) {
        var a = document.createElement('a'); a.href = row.view_url; a.textContent = label || ''; if (cls) a.className = cls; return a;
    }
    window.projectNameFormatter = function (value, row) {
        var name = text('div', '', 'project-directory-name');
        name.append(link(row, value), text('small', row.code, 'text-muted'));
        return name.outerHTML;
    };
    window.projectStatusFormatter = function (value, row) {
        var span = document.createElement('span'); span.className = 'project-status';
        if (['active','planned','suspended','ended'].includes(row.status_key)) span.classList.add('project-status-'+row.status_key);
        span.textContent = value || ''; return span.outerHTML;
    };
    window.projectDatesFormatter = function (_, row) {
        var dates = text('div', '', 'project-directory-dates');
        [['start', table.dataset.startLabel], ['end', table.dataset.endLabel]].forEach(function ([field, label]) {
            var line = text('div');
            var time = text('time', row[field + '_display']);
            if (row[field + '_date']) time.dateTime = row[field + '_date'];
            line.append(text('span', label), time);
            dates.append(line);
        });
        if (row.deadline) dates.append(text('small', row.deadline, 'text-muted'));
        return dates.outerHTML;
    };
    window.projectValueFormatter = function (values) {
        if (!values?.length) return text('span', table.dataset.emptyValue, 'text-muted').outerHTML;
        var group = text('div', '', 'project-directory-value');
        values.forEach(function (value) { group.append(text('strong', value)); });
        return group.outerHTML;
    };
    window.projectUntrackedFormatter = function () {
        var unavailable = text('span', '—', 'text-muted');
        unavailable.title = table.dataset.notTracked;
        unavailable.setAttribute('aria-label', table.dataset.notTracked);
        return unavailable.outerHTML;
    };
    window.projectAssetStatusFormatter = function (statuses) {
        if (!statuses?.length) return text('span', table.dataset.noAssets, 'text-muted').outerHTML;

        var strip = text('div', '', 'project-directory-statuses');
        strip.setAttribute('role', 'group');
        strip.setAttribute('aria-label', table.dataset.statusLabel);
        statuses.forEach(function (status) {
            var segment = text('button', '', 'project-directory-status-segment');
            segment.type = 'button';
            segment.style.flexGrow = status.count;
            segment.style.setProperty('border-radius', '0', 'important');
            segment.dataset.tone = status.tone || '';
            if (status.color) segment.style.backgroundColor = status.color;
            segment.setAttribute('aria-label', status.label + ' · ' + status.count);
            strip.append(segment);
        });
        return strip.outerHTML;
    };

    if (table) {
        var tooltip = text('div', '', 'project-directory-status-tooltip');
        tooltip.setAttribute('popover', 'manual');
        tooltip.setAttribute('role', 'tooltip');
        document.body.append(tooltip);
        var activeSegment = null, pinned = false, closeTimer;
        var segmentSelector = '.project-directory-status-segment';

        function closeStatusTooltip() {
            clearTimeout(closeTimer);
            tooltip.hidePopover();
            activeSegment = null;
            pinned = false;
        }

        function showStatusTooltip(segment) {
            clearTimeout(closeTimer);
            activeSegment = segment;
            tooltip.textContent = segment.getAttribute('aria-label');
            tooltip.showPopover();
            positionStatusTooltip();
        }

        function positionStatusTooltip() {
            if (!activeSegment) return;
            var anchor = activeSegment.getBoundingClientRect();
            var viewportHeight = document.documentElement.clientHeight;
            if (!activeSegment.isConnected || anchor.bottom <= 0 || anchor.top >= viewportHeight) {
                closeStatusTooltip();
                return;
            }
            var bounds = tooltip.getBoundingClientRect();
            var centered = anchor.left + (anchor.width - bounds.width) / 2;
            tooltip.style.left = Math.max(8, Math.min(centered, document.documentElement.clientWidth - bounds.width - 8)) + 'px';
            var top = anchor.top >= bounds.height + 8 ? anchor.top - bounds.height : anchor.bottom;
            tooltip.style.top = Math.max(8, Math.min(top, viewportHeight - bounds.height - 8)) + 'px';
        }

        table.addEventListener('pointerover', function (event) {
            var segment = event.target.closest(segmentSelector);
            if (segment && event.pointerType === 'mouse' && !pinned) showStatusTooltip(segment);
        });
        table.addEventListener('pointerout', function (event) {
            if (event.target === activeSegment && !pinned && document.activeElement !== activeSegment) {
                closeTimer = setTimeout(closeStatusTooltip, 120);
            }
        });
        tooltip.addEventListener('pointerenter', function () { clearTimeout(closeTimer); });
        tooltip.addEventListener('pointerleave', function () {
            if (!pinned && document.activeElement !== activeSegment) closeStatusTooltip();
        });
        table.addEventListener('focusin', function (event) {
            if (event.target.matches(segmentSelector)) {
                pinned = false;
                showStatusTooltip(event.target);
            }
        });
        table.addEventListener('focusout', function (event) {
            if (event.target === activeSegment && !pinned) closeStatusTooltip();
        });
        document.addEventListener('click', function (event) {
            var segment = event.target.closest(segmentSelector);
            if (segment && table.contains(segment) && !(pinned && activeSegment === segment)) {
                showStatusTooltip(segment);
                pinned = true;
            } else if (!tooltip.contains(event.target)) {
                closeStatusTooltip();
            }
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && activeSegment) closeStatusTooltip();
        });
        document.addEventListener('scroll', positionStatusTooltip, true);
        window.addEventListener('resize', positionStatusTooltip);
    }
    window.projectAttentionFormatter = function (count, row) {
        if (!count) return text('span', table.dataset.noAttention, 'text-muted').outerHTML;
        var target = new URL(row.view_url);
        target.searchParams.set('tab', 'assets');
        target.searchParams.set('stage', 'attention');
        return link({view_url: target.href}, String(count), 'project-attention').outerHTML;
    };
})();
