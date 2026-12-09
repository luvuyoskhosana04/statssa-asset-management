(function () {
    'use strict';
    function composition(rows, financial) {
        var sorted = rows.slice().sort(function (a, b) { return Number(financial ? b.amount : b.count) - Number(financial ? a.amount : a.count) || a.label.localeCompare(b.label); });
        var total = sorted.reduce(function (sum, row) { return sum + Number(financial ? row.amount : row.count); }, 0);
        return {total: total, rows: sorted.map(function (row) { return {id: row.id, label: row.label, value: Number(financial ? row.amount : row.count), share: total > 0 ? Number(financial ? row.amount : row.count) / total : 0}; })};
    }
    function formatShare(share, financial, locale) {
        var formatter = new Intl.NumberFormat(locale || 'en', {style: 'percent', maximumFractionDigits: financial ? 2 : 1});
        var threshold = financial ? 0.0001 : 0.001;
        if (share > 0 && share < threshold) return '<' + formatter.format(threshold);
        if (share < 1 && share > 1 - threshold) return '>' + formatter.format(1 - threshold);
        return formatter.format(share);
    }
    if (typeof module !== 'undefined' && module.exports) { module.exports = {composition: composition, formatShare: formatShare}; return; }
    var ns = 'http://www.w3.org/2000/svg';
    var colors = ['var(--ui-chart-series-2)', 'var(--ui-chart-series-1)', 'var(--ui-chart-series-3)', 'var(--ui-chart-series-4)', 'var(--ui-chart-series-5)', 'var(--ui-chart-series-6)', 'var(--ui-chart-series-2)', 'var(--ui-chart-series-3)'];
    function node(tag, className, text) { var element = document.createElement(tag); if (className) element.className = className; if (text !== undefined) element.textContent = text; return element; }
    function svgNode(tag, attributes) { var element = document.createElementNS(ns, tag); Object.keys(attributes).forEach(function (key) { element.setAttribute(key, attributes[key]); }); return element; }
    var columnTooltipId = 0;
    function columns(container, rows, options) {
        container.replaceChildren(); container.classList.add('dc-chart');
        if (!rows.length) return;
        var max = Math.max.apply(null, rows.map(function (row) { return row.value; }).concat([0]));
        var min = Math.min.apply(null, rows.map(function (row) { return row.value; }).concat([0]));
        var range = max - min || 1, zero = -min / range * 100;
        var inspector = node('div', 'dc-inspector'); inspector.hidden = true;
        inspector.id = 'dc-tooltip-' + (++columnTooltipId); inspector.setAttribute('role', 'tooltip');
        var info = node('span', 'dc-inspector-label'), amount = node('strong', 'dc-inspector-value');
        inspector.append(info, amount); container.append(inspector);
        var plot = node('div', 'dc-plot');
        plot.style.setProperty('--dc-zero', zero + '%');
        var buttons = [], active = null, activeShow = null;
        function hide() {
            inspector.hidden = true;
            buttons.forEach(function (item) { item.classList.remove('is-selected'); item.removeAttribute('aria-describedby'); });
            active = null; activeShow = null;
        }
        rows.forEach(function (row, index) {
            var button = node('button', 'dc-column'); button.type = 'button';
            button.setAttribute('aria-label', row.label + ': ' + options.format(row.value));
            var measure = node('span', 'dc-column-measure'); measure.setAttribute('aria-hidden', 'true');
            var bar = node('span', 'dc-bar');
            bar.style.height = Math.abs(row.value) / range * 100 + '%';
            bar.style.bottom = (row.value < 0 ? zero - Math.abs(row.value) / range * 100 : zero) + '%';
            if (!row.value) bar.classList.add('is-zero');
            if (row.value < 0) bar.classList.add('is-negative');
            measure.appendChild(bar); button.append(measure, node('span', 'dc-column-label', row.label));
            function show() {
                buttons.forEach(function (item) { item.classList.toggle('is-selected', item === button); item.removeAttribute('aria-describedby'); });
                active = button; activeShow = show; button.setAttribute('aria-describedby', inspector.id);
                info.textContent = row.label; amount.textContent = options.format(row.value); inspector.hidden = false;
                var bounds = container.getBoundingClientRect(), mark = bar.getBoundingClientRect(), graph = measure.getBoundingClientRect();
                var width = inspector.offsetWidth, height = inspector.offsetHeight;
                var left = Math.max(4, Math.min(mark.left + mark.width / 2 - bounds.left - width / 2, bounds.width - width - 4));
                var top = Math.max(4, Math.min(mark.top - bounds.top + 8, graph.bottom - bounds.top - height - 8));
                inspector.style.left = left + 'px'; inspector.style.top = top + 'px';
            }
            button.addEventListener('mouseenter', show);
            button.addEventListener('focus', show);
            button.addEventListener('click', show);
            button.addEventListener('mouseleave', function () { if (!button.matches(':focus-visible')) hide(); });
            button.addEventListener('blur', function () { if (active === button) hide(); });
            button.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') { hide(); event.preventDefault(); return; }
                var target = event.key === 'ArrowRight' ? index + 1 : event.key === 'ArrowLeft' ? index - 1 : event.key === 'Home' ? 0 : event.key === 'End' ? rows.length - 1 : null;
                if (target !== null) { event.preventDefault(); buttons[(target + buttons.length) % buttons.length].focus(); }
            });
            buttons.push(button); plot.appendChild(button);
        });
        container.appendChild(plot);
        plot.addEventListener('scroll', function () { if (active && active.matches(':focus-visible')) activeShow(); else hide(); }, {passive: true});
        container.addEventListener('mouseleave', function () { if (!active || !active.matches(':focus-visible')) hide(); });
        var axis = node('div', 'dc-scale'); axis.setAttribute('aria-hidden', 'true');
        axis.append(node('span', '', options.format(min)), node('span', '', options.format(max))); container.appendChild(axis);
        requestAnimationFrame(function () {
            if (plot.clientWidth && plot.scrollWidth > plot.clientWidth) {
                var index = Math.max(0, rows.findIndex(function (row) { return row.value === max; }));
                var initial = buttons[index];
                plot.scrollLeft = Math.max(0, initial.offsetLeft - plot.clientWidth / 2 + initial.offsetWidth / 2);
            }
        });
    }

    function render(name, source, financial, copy, options = {}) {
        var type = {categories: 'donut', locations: 'donut', cost_manufacturer: 'cost-bars', cost_department: 'cost-bars'}[name];
        if (!type) return false;
        var card = document.querySelector('[data-insight-chart="' + name + '"]'); if (!card) return true;
        var body = card.querySelector('.insight-bars'), expand = card.querySelector('.insight-expand'), data = composition(source, financial);
        if (data.rows.some(function (row) { return row.value < 0; })) type = 'ranked';
        var locale = document.documentElement.lang || 'en';
        var numbers = new Intl.NumberFormat(locale, financial ? {minimumFractionDigits: 2, maximumFractionDigits: 2} : {});
        var compact = new Intl.NumberFormat(locale, {notation: 'compact', maximumFractionDigits: 1});
        var prefix = options.currency ? options.currency + ' ' : '';
        var format = function (value) { return prefix + numbers.format(value); };
        var limit = 6;
        var interactiveDonut = name === 'locations' && type === 'donut';
        var colorFor = function (row, index) {
            return colors[(options.colorIndex?.get(row.id) ?? index) % colors.length];
        };
        var expanded = false, max = Math.max.apply(null, data.rows.map(function (row) { return row.value; }).concat([0]));
        function draw() {
            body.replaceChildren(); body.classList.add('insight-chart-variant'); body.dataset.visual = type;
            body.classList.toggle('is-expanded', expanded); if (expanded) body.tabIndex = 0; else body.removeAttribute('tabindex');
            expand.hidden = interactiveDonut || data.rows.length <= limit;
            expand.setAttribute('aria-expanded', String(expanded));
            expand.textContent = expanded ? copy.chart_show_less : copy.chart_show_all.replace(':count', data.rows.length.toLocaleString(locale));
            if (!data.rows.length) { body.appendChild(node('p', 'help-block', options.empty || copy.chart_empty)); return; }
            var visible = expanded ? data.rows : data.rows.slice(0, limit);
            var layout = node('div', type === 'donut' ? 'insight-donut-layout' : 'insight-variant-layout');
            if (type === 'columns') {
                columns(layout, expanded ? data.rows : data.rows.slice(0, 6), {format: function (value) { return numbers.format(value); }});
                body.appendChild(layout); return;
            }
            if (type === 'donut') {
                var graphic = node('div', 'insight-donut-graphic'); 
                var svg = svgNode('svg', {viewBox: '0 0 160 160', 'aria-hidden': String(!interactiveDonut)}), radius = 62, circumference = 2 * Math.PI * radius, offset = 0;
                var tooltip, tooltipName, tooltipValue, tooltipContext, hovered, focused;
                if (interactiveDonut) {
                    tooltip = node('div', 'location-slice-tooltip');
                    tooltipName = node('span');
                    tooltipValue = node('strong');
                    tooltipContext = node('span');
                    tooltip.append(tooltipName, tooltipValue, tooltipContext);
                    tooltip.hidden = true;
                    tooltip.setAttribute('aria-hidden', 'true');
                }
                function showSlice() {
                    var row = hovered || focused;
                    tooltip.hidden = !row;
                    if (!row) return;
                    tooltipName.textContent = row.label;
                    tooltipValue.textContent = format(row.value) + ' · ' + formatShare(row.share, financial, locale);
                    tooltipContext.textContent = options.sliceContext ? options.sliceContext(row) : copy.chart_active_assets;
                }
                svg.appendChild(svgNode('circle', {cx: 80, cy: 80, r: radius, fill: 'none', stroke: 'var(--ui-line)', 'stroke-width': 18}));
                var hasSegments = data.rows.filter(function (row) { return row.share > 0; }).length > 1;
                data.rows.forEach(function (row, index) {
                    if (row.share <= 0) return;
                    var length = row.share * circumference;
                    var gap = interactiveDonut && hasSegments ? Math.min(2, length / 4) : 0;
                    var slice = svgNode('circle', {cx: 80, cy: 80, r: radius, fill: 'none', stroke: colorFor(row, index), 'stroke-width': 18,
                        'stroke-dasharray': (length - gap) + ' ' + (circumference - length + gap), 'stroke-dashoffset': -offset, transform: 'rotate(-90 80 80)'});
                    if (interactiveDonut) {
                        var link = svgNode('a', {
                            href: options.rowLink(row),
                            tabindex: '0',
                            class: 'location-donut-link',
                            'aria-label': [copy.chart_open_group.replace(':group', row.label), format(row.value), formatShare(row.share, financial, locale), options.sliceContext ? options.sliceContext(row) : copy.chart_active_assets].join(', ')
                        });
                        slice.setAttribute('class', 'location-donut-slice');
                        link.appendChild(slice);
                        link.addEventListener('pointerenter', function () { hovered = row; showSlice(); });
                        link.addEventListener('pointerleave', function () { hovered = null; showSlice(); });
                        link.addEventListener('focus', function () { focused = row; showSlice(); });
                        link.addEventListener('blur', function () { focused = null; showSlice(); });
                        link.addEventListener('keydown', function (event) {
                            if (event.key !== 'Escape' || tooltip.hidden) return;
                            hovered = focused = null;
                            showSlice();
                            event.preventDefault();
                        });
                        svg.appendChild(link);
                    } else {
                        svg.appendChild(slice);
                    }
                    offset += row.share * circumference;
                });
                graphic.appendChild(svg);
                var center = node('div', 'insight-donut-center'), totalNumber = node('strong');
                if (financial) {
                    totalNumber.textContent = prefix + compact.format(data.total);
                    totalNumber.title = format(data.total);
                    totalNumber.setAttribute('aria-label', format(data.total));
                } else window.StatsDashboardNumbers.count(totalNumber, data.total, numbers.format);
                center.append(totalNumber, node('span', '', options.totalLabel || copy.chart_active_assets));
                graphic.appendChild(center);
                if (interactiveDonut) graphic.appendChild(tooltip);
                layout.appendChild(graphic);
                if (interactiveDonut) { body.appendChild(layout); return; }
            }
            var list = node('ul', 'insight-variant-list');
            visible.forEach(function (row, index) {
                var li = node('li'), label = node(options.rowLink ? 'a' : 'span', 'insight-variant-label', row.label);
                var value = node('strong', 'insight-variant-value');
                if (options.rowLink) {
                    label.href = options.rowLink(row);
                    label.classList.add('insight-row-link');
                    label.setAttribute('aria-label', copy.chart_open_group.replace(':group', row.label));
                }
                (financial ? window.StatsDashboardNumbers.set : window.StatsDashboardNumbers.count)(value, row.value, format);
                if (type === 'cost-bars') {
                    var costTrack = node('span', 'insight-cost-bar-track');
                    var fill = node('span');
                    costTrack.setAttribute('aria-hidden', 'true');
                    fill.style.width = (max > 0 ? row.value / max * 100 : 0) + '%';
                    costTrack.appendChild(fill);
                    li.append(label, value, costTrack);
                } else if (type === 'dots') {
                    var track = node('span', 'insight-dot-track'); track.setAttribute('aria-hidden', 'true');
                    var point = node('span', 'insight-dot-point'); point.style.left = (max > 0 ? row.value / max * 100 : 0) + '%'; track.appendChild(point);
                    li.append(label, track, value);
                } else if (type === 'ranked') {
                    li.append(node('span', 'insight-rank', (index + 1).toLocaleString(locale)), label, value);
                } else {
                    var swatch = node('span', 'insight-variant-swatch');
                    swatch.setAttribute('aria-hidden', 'true');
                    swatch.style.backgroundColor = colorFor(row, index);
                    var measure = node('span', 'insight-variant-measure'); measure.append(value, node('span', 'insight-variant-share', formatShare(row.share, financial, locale)));
                    li.append(swatch, label, measure);
                }
                list.appendChild(li);
            });
            layout.appendChild(list); body.appendChild(layout);
            if (type === 'dots') { var axis = node('div', 'insight-dot-axis'); axis.setAttribute('aria-hidden', 'true'); axis.append(node('span', '', '0'), node('span', '', numbers.format(max))); body.appendChild(axis); }
        }
        expand.onclick = function () { expanded = !expanded; draw(); }; draw();
        return true;
    }
    window.StatsDashboardCharts = {render: render, columns: columns};
})();
