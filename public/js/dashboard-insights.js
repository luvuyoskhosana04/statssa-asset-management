(function () {
    'use strict';
    var root = document.getElementById('dashboard-insights');
    if (!root) return;
    var copy = JSON.parse(root.dataset.copy), payload = null;
    var locale = document.documentElement.lang || 'en';
    var numbers = new Intl.NumberFormat(locale), decimals = new Intl.NumberFormat(locale, {maximumFractionDigits: 1});
    var money = new Intl.NumberFormat(locale, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    var message = document.getElementById('insights-message'), retry = document.getElementById('insights-retry');
    function currencyLabel(code) { return code === 'ZAR' ? 'R' : code; }
    function assetChartUrl(base, group, value, currency) {
        var url = new URL(base, window.location.href);
        if (!url.searchParams.has('status_type')) url.searchParams.set('status_type', 'Active');
        url.searchParams.set('chart_group', group);
        if (value !== undefined) url.searchParams.set('chart_value', value ?? 'none');
        if (currency) url.searchParams.set('chart_currency', currency);
        return url.href;
    }
    function chartRowUrl(group, value, currency) {
        return assetChartUrl(root.dataset.assetUrl, group, value, currency);
    }
    function setChartLabel(label, row, linkFor) {
        label.textContent = row.label;
        if (linkFor) {
            label.href = linkFor(row);
            label.classList.add('insight-row-link');
        }
    }
    function text(id, value) { var el = document.getElementById(id); if (el) el.textContent = value; }
    function interpolate(template, values) { return Object.keys(values).reduce(function (s, key) { return s.replace(':' + key, values[key]); }, template); }
    var reveal = window.IntersectionObserver ? new IntersectionObserver(function (entries) { entries.forEach(function (entry) { if (entry.isIntersecting) { entry.target.classList.add('is-revealed'); reveal.unobserve(entry.target); } }); }, {threshold: 0.05}) : null;
    function revealBars(body) {
        body.classList.remove('is-revealed');
        if (reveal && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) reveal.observe(body);
        else body.classList.add('is-revealed');
    }
    function statusMeters(card, rows) {
        var body = card.querySelector('.insight-bars'), button = card.querySelector('.insight-expand');
        body.classList.add('insight-status-meters');
        var total = payload.assets.total, expanded = false;
        var colors = new Map([
            [root.dataset.ready, 'var(--ui-status-ready)'],
            [root.dataset.deployed, 'var(--ui-status-deployed)'],
            [root.dataset.pending, 'var(--ui-status-pending)'],
            [root.dataset.repair, 'var(--ui-status-validation)'],
            [root.dataset.broken, 'var(--ui-chart-series-4)'],
            [root.dataset.lost, 'var(--stats-terracotta-500)']
        ]);
        var additionalColors = ['var(--ui-chart-series-5)', 'var(--ui-chart-series-6)', 'var(--ui-chart-license)'];
        var nextColor = 0;

        rows = rows.filter(function (row) { return row.count > 0; }).sort(function (a, b) { return a.label.localeCompare(b.label); }).map(function (row) {
            return {...row, color: colors.get(row.label) || additionalColors[nextColor++ % additionalColors.length]};
        }).sort(function (a, b) { return b.count - a.count || a.label.localeCompare(b.label); });

        function draw() {
            body.replaceChildren();
            var archived = document.createElement('p');
            archived.className = 'status-archive-note';
            archived.textContent = interpolate(copy.chart_archived_assets, {count: numbers.format(payload.assets.archived)});

            if (!rows.length) {
                var empty = document.createElement('p');
                empty.className = 'help-block';
                empty.textContent = copy.chart_no_active_assets;
                body.append(empty, archived);
                button.hidden = true;
                return;
            }
            var overview = document.createElement('div');
            overview.className = 'status-composition-overview';
            var totalLabel = document.createElement('div');
            totalLabel.className = 'status-estate-total';
            var totalNumber = document.createElement('strong'), totalCaption = document.createElement('span');
            window.StatsDashboardNumbers.count(totalNumber, total, numbers.format);
            totalCaption.textContent = copy.chart_active_assets;
            totalLabel.append(totalNumber, totalCaption);

            var composition = document.createElement('div'), list = document.createElement('ul');
            composition.className = 'status-composition-track';
            list.className = 'status-legend';

            var visible = expanded || rows.length <= 6 ? rows : rows.slice(0, 6).concat({
                label: copy.chart_other_statuses,
                count: rows.slice(6).reduce(function (sum, row) { return sum + row.count; }, 0),
                color: 'var(--ui-muted)',
                isOther: true
            });
            visible.forEach(function (row) {
                var share = decimals.format(row.count / total * 100) + '%';
                var count = numbers.format(row.count);
                var segment = document.createElement('span');
                segment.style.flexGrow = row.count;
                segment.style.setProperty('--status-color', row.color);
                segment.title = row.label + ' · ' + count + ' · ' + share;
                segment.tabIndex = 0;
                segment.setAttribute('role', 'img');
                segment.setAttribute('aria-label', segment.title);
                composition.appendChild(segment);

                var item = document.createElement('li');
                var swatch = document.createElement('span'), label = document.createElement(row.isOther ? 'span' : 'a');
                var value = document.createElement('strong'), percent = document.createElement('span');
                swatch.className = 'status-legend-swatch';
                swatch.style.setProperty('--status-color', row.color);
                swatch.setAttribute('aria-hidden', 'true');
                label.className = 'status-legend-label';
                setChartLabel(label, row, row.isOther ? null : function (item) { return chartRowUrl('status', item.label); });
                value.className = 'status-legend-count';
                value.textContent = count;
                percent.className = 'status-legend-percent';
                percent.textContent = share;
                segment.addEventListener('pointerenter', function (event) {
                    if (event.pointerType !== 'touch') item.classList.add('is-hovered');
                });
                segment.addEventListener('pointerleave', function () { item.classList.remove('is-hovered'); });
                segment.addEventListener('focus', function () { item.classList.add('is-focused'); });
                segment.addEventListener('blur', function () { item.classList.remove('is-focused'); });
                item.append(swatch, label, value, percent);
                list.appendChild(item);
            });
            overview.append(totalLabel, composition);
            body.append(overview, list, archived);
            button.hidden = rows.length <= 6;
            button.textContent = expanded ? copy.chart_show_less : interpolate(copy.chart_show_all, {count: numbers.format(rows.length)});
            button.setAttribute('aria-expanded', String(expanded));
        }

        button.onclick = function () { expanded = !expanded; draw(); };
        draw();
    }
    function chart(name, rows, financial, options = {}) {
        var card = document.querySelector('[data-insight-chart="' + name + '"]');
        if (!card) return;
        if (name === 'statuses') { statusMeters(card, rows); return; }
        if (window.StatsDashboardCharts && window.StatsDashboardCharts.render(name, rows, financial, copy, options)) return;
        var body = card.querySelector('.insight-bars'), button = card.querySelector('.insight-expand');
        rows = rows.slice().sort(function (a, b) { return (financial ? b.amount - a.amount : b.count - a.count) || a.label.localeCompare(b.label); });
        var max = Math.max.apply(null, rows.map(function (row) { return financial ? row.amount : row.count; }).concat([0]));
        var format = financial ? function (value) { return options.currency + ' ' + money.format(value); } : numbers.format;
        body.style.setProperty('--insight-value-width', Math.max(40, format(max).length * 7 + 6) + 'px');
        var expanded = false;
        function draw() {
            body.replaceChildren();
            if (!rows.length) { var empty = document.createElement('p'); empty.className = 'help-block'; empty.textContent = copy.chart_empty; body.appendChild(empty); return; }
            var list = document.createElement('ul'); list.className = 'insight-bar-list';
            (expanded ? rows : rows.slice(0, 6)).forEach(function (row) {
                var value = financial ? row.amount : row.count;
                var li = document.createElement('li'), label = document.createElement(options.rowLink ? 'a' : 'span'), track = document.createElement('span'), bar = document.createElement('span'), count = document.createElement('strong');
                label.className = 'insight-bar-label'; setChartLabel(label, row, options.rowLink);
                track.className = 'insight-bar-track'; track.setAttribute('aria-hidden', 'true');
                bar.className = 'insight-bar-fill'; bar.style.width = (max > 0 ? Math.max(0, value / max * 100) : 0) + '%'; bar.style.backgroundColor = 'var(--ui-primary-button, var(--ui-accent))';
                count.className = 'insight-bar-count'; count.textContent = format(value);
                track.appendChild(bar); li.append(label, track, count); list.appendChild(li);
            });
            body.appendChild(list);
            if (expanded && rows.length > 6) body.setAttribute('tabindex', '0'); else body.removeAttribute('tabindex');
            var axis = document.createElement('div'); axis.className = 'insight-bar-axis'; axis.setAttribute('aria-hidden', 'true');
            [0, max].forEach(function (n) { var tick = document.createElement('span'); tick.textContent = format(n); axis.appendChild(tick); });
            body.appendChild(axis);
            revealBars(body);
            button.hidden = rows.length <= 6;
            button.textContent = expanded ? copy.chart_show_less : interpolate(copy.chart_show_all, {count: numbers.format(rows.length)});
            button.setAttribute('aria-expanded', String(expanded));
        }
        button.onclick = function () { expanded = !expanded; draw(); };
        draw();
    }
    function locationLabels(locations) {
        var locationsById = new Map(locations.map(function (row) { return [row.id, row]; }));
        var duplicateLabels = new Map();
        locations.forEach(function (row) { duplicateLabels.set(row.label, (duplicateLabels.get(row.label) || 0) + 1); });
        return function (row) {
            var parent = locationsById.get(locationsById.get(row.id)?.parent_id);
            if (duplicateLabels.get(row.label) > 1 && parent) return {...row, label: row.label + ' · ' + parent.label};
            return row;
        };
    }
    function renderLocationChart(assets) {
        var card = document.querySelector('[data-insight-chart="locations"]');
        if (!card || !window.StatsDashboardCharts) return;
        var panel = card.querySelector('#location-chart-panel');
        var tabs = [...card.querySelectorAll('[role="tab"]')];
        var summary = card.querySelector('.location-chart-summary');
        var currencyField = card.querySelector('.location-chart-currency');
        var currency = currencyField.querySelector('select');
        var locations = assets.locations.filter(function (row) { return row.count > 0; });
        var provincesByLocation = new Map(assets.locations.map(function (row) { return [row.id, row.province_group]; }));
        function provinceTotals(rows, measure) {
            var groups = new Map();
            rows.forEach(function (row) {
                var province = provincesByLocation.get(row.id);
                var id = province?.key || panel.dataset.unknownProvinceKey;
                if (!groups.has(id)) groups.set(id, {id: id, label: province?.label || panel.dataset.unknownProvince, [measure]: 0});
                groups.get(id)[measure] += Number(row[measure]);
            });
            return [...groups.values()];
        }
        var countProvinces = provinceTotals(locations, 'count');
        var provinceCounts = new Map(countProvinces.map(function (row) { return [row.id, row.count]; }));
        var colorIndex = new Map(countProvinces.map(function (row, index) { return [row.id, index]; }));
        var totals = assets.costs.totals;
        currency.replaceChildren(...totals.map(function (row) { return new Option(currencyLabel(row.currency), row.currency); }));
        if (totals.some(function (row) { return row.currency === 'ZAR'; })) currency.value = 'ZAR';
        summary.querySelector('[data-location-total]').textContent = numbers.format(assets.total);
        summary.querySelector('[data-location-count]').textContent = numbers.format(locations.filter(function (row) { return row.id != null; }).length);
        summary.hidden = false;
        var countAction = card.querySelector('.insight-chart-action');
        var valueAction = card.querySelector('.insight-location-value-action');
        var selected = 0;
        function draw(index) {
            selected = index;
            var showValue = selected === 1;
            var current = totals.find(function (row) { return row.currency === currency.value; });
            summary.querySelector('[data-location-value]').textContent = current ? currencyLabel(current.currency) + ' ' + money.format(current.amount) : '—';
            currencyField.hidden = !showValue || totals.length < 2;
            countAction.hidden = showValue;
            valueAction.hidden = !showValue || !current;
            if (current) valueAction.href = chartRowUrl('location', undefined, current.currency);
            tabs.forEach(function (tab, position) {
                tab.setAttribute('aria-selected', String(position === selected));
                tab.tabIndex = position === selected ? 0 : -1;
            });
            panel.setAttribute('aria-labelledby', tabs[selected].id);
            var rows = showValue ? provinceTotals(assets.costs.location.filter(function (row) { return row.currency === currency.value; }), 'amount') : countProvinces;
            window.StatsDashboardCharts.render('locations', rows, showValue, copy, {
                colorIndex: colorIndex,
                rowLink: function (row) { return chartRowUrl('province', row.id, showValue ? currency.value : ''); },
                sliceContext: showValue ? function (row) {
                    return interpolate(panel.dataset.provinceAssets, {count: numbers.format(provinceCounts.get(row.id) || 0)});
                } : null,
                totalLabel: showValue ? panel.dataset.valueLabel : copy.chart_active_assets,
                currency: showValue ? currencyLabel(currency.value) : '',
                empty: showValue ? panel.dataset.emptyValue : copy.chart_no_active_assets
            });
        }
        tabs.forEach(function (tab, index) {
            tab.onclick = function () { draw(index); };
            tab.onkeydown = function (event) {
                var next = {ArrowLeft: 1 - index, ArrowRight: 1 - index, Home: 0, End: 1}[event.key];
                if (next === undefined) return;
                event.preventDefault();
                draw(next);
                tabs[next].focus();
            };
        });
        currency.onchange = function () { draw(selected); };
        draw(0);
    }
    function renderCosts() {
        if (!payload.assets) return;
        var costs = payload.assets.costs;
        var total = costs.totals.find(function (row) { return row.currency === 'ZAR'; }) || costs.totals[0];
        var currency = total ? total.currency : '';
        if (window.StatsPurchaseCost) window.StatsPurchaseCost.render(costs.timeline || [], currency, currencyLabel(currency));
        if (total) window.StatsDashboardNumbers.set(document.getElementById('insight-cost-total'), total.amount, function (value) { return currencyLabel(total.currency) + ' ' + money.format(value); });
        else text('insight-cost-total', copy.chart_empty);
        text('insight-priced-count', total ? interpolate(copy.chart_priced, {count: numbers.format(total.priced)}) : '');
        ['location', 'manufacturer', 'department'].forEach(function (group) {
            var rows = (costs[group] || []).filter(function (row) { return row.currency === currency; });
            if (group === 'location') rows = rows.map(locationLabels(payload.assets.locations));
            var action = document.querySelector('[data-insight-chart="cost_' + group + '"] .insight-chart-action');
            if (action) {
                action.hidden = !rows.length;
                if (rows.length) action.href = chartRowUrl(group, undefined, currency);
            }
            chart('cost_' + group, rows, true, {
                currency: currencyLabel(currency),
                rowLink: function (row) { return chartRowUrl(group, row.id, currency); }
            });
        });
    }
    function alertValue(element, valuation) {
        element.hidden = !valuation;
        if (!valuation) return;
        var values = valuation.totals.map(function (row) { return currencyLabel(row.currency) + ' ' + money.format(row.amount); });
        element.replaceChildren();
        if (values.length > 2) {
            var details = document.createElement('details'), summary = document.createElement('summary');
            summary.textContent = interpolate(copy.chart_alert_currencies, {count: numbers.format(values.length)}); details.appendChild(summary);
            values.forEach(function (value) { var line = document.createElement('p'); line.textContent = value; details.appendChild(line); }); element.appendChild(details);
        } else if (values.length) {
            element.textContent = interpolate(copy.chart_alert_value, {value: values.join(' / ')});
        }
        if (valuation.unpriced) {
            var template = valuation.unpriced === 1 ? copy.chart_alert_unpriced_one : copy.chart_alert_unpriced;
            element.appendChild(Object.assign(document.createElement('span'), {
                className: 'alert-unpriced',
                textContent: interpolate(template, {count: numbers.format(valuation.unpriced)})
            }));
        }
    }
    function renderAttention(data) {
        var stock = document.getElementById('insight-low-stock');
        stock.hidden = data.low_stock === 0;
        text('insight-low-stock-count', interpolate(data.low_stock === 1 ? copy.attention_low_stock_one : copy.attention_low_stock_many, {
            count: numbers.format(data.low_stock)
        }));

        var acknowledgementCount = document.getElementById('insight-acknowledgements-count');
        if (acknowledgementCount) {
            var overdueAcknowledgements = data.overdue_acknowledgements;
            acknowledgementCount.textContent = numbers.format(overdueAcknowledgements);
            acknowledgementCount.hidden = overdueAcknowledgements === 0;
            document.getElementById('insight-acknowledgements-empty').hidden = overdueAcknowledgements > 0;
        }

        var dateFormat = new Intl.DateTimeFormat(locale === 'en-US' ? 'en-ZA' : locale, {day: 'numeric', month: 'short', year: 'numeric'});
        if (data.assets || data.offboarding !== null) {
            var start = new Date(data.start + 'T12:00:00'), end = new Date(data.end + 'T12:00:00');
            text('insight-summary-period', interpolate(copy.chart_period, {range: dateFormat.formatRange(start, end)}));
        }
        root.querySelectorAll('[data-attention-date]').forEach(function (detail) {
            var key = detail.dataset.attentionDate;
            var date = data[key] || data.assets?.[key];
            detail.hidden = !date;
            if (date) {
                var time = detail.querySelector('time');
                time.dateTime = date;
                time.textContent = dateFormat.format(new Date(date + 'T12:00:00'));
            }
        });
        root.querySelectorAll('[data-insight-value]').forEach(function (el) {
            var key = el.dataset.insightValue;
            window.StatsDashboardNumbers.count(el, key === 'offboarding' ? data.offboarding : data.assets[key], numbers.format);
        });
        if (!data.assets) return;

        var assets = data.assets, hasOverdue = assets.overdue > 0;
        var returns = document.getElementById('insight-returns');
        var headline = document.getElementById('insight-returns-headline');
        var upcoming = document.getElementById('insight-returns-due');
        var upcomingText = interpolate(copy.attention_returns_upcoming, {count: numbers.format(assets.due)});
        var overdueCopy = assets.overdue === 1 ? copy.attention_overdue_one : copy.attention_overdue_many;
        returns.classList.toggle('has-overdue', hasOverdue);
        var headlineParts = (hasOverdue ? overdueCopy : copy.attention_returns_upcoming).split(':count');
        var headlineCount = document.createElement('span');
        headlineCount.className = 'insight-returns-count';
        headlineCount.textContent = numbers.format(hasOverdue ? assets.overdue : assets.due);
        headline.replaceChildren(headlineParts[0], headlineCount, headlineParts[1] || '');
        if (hasOverdue) headline.removeAttribute('aria-describedby');
        else headline.setAttribute('aria-describedby', 'insight-summary-period');
        upcoming.textContent = upcomingText;
        upcoming.hidden = !hasOverdue;
        document.getElementById('insight-review-overdue').hidden = !hasOverdue;
        document.getElementById('insight-review-upcoming').hidden = hasOverdue;

        ['due_value', 'warranty_value'].forEach(function (key) {
            var element = root.querySelector('[data-alert-value="' + key + '"]');
            if (element) alertValue(element, assets[key]);
        });
    }
    function render(data) {
        payload = data;
        renderAttention(data);
        if (!data.assets) return;
        var assets = data.assets;
        chart('statuses', assets.statuses, false);
        chart('categories', assets.categories, false, {rowLink: function (row) { return chartRowUrl('category', row.id); }});
        renderLocationChart(assets);
        var table = document.getElementById('insight-deployable-rows'); table.replaceChildren();
        var deployableUrl = document.getElementById('insight-deployable-link').href;
        assets.categories.forEach(function (row) {
            var tr = document.createElement('tr');
            [row.label, numbers.format(row.available), numbers.format(row.count), decimals.format(row.count ? row.available / row.count * 100 : 0) + '%'].forEach(function (value, index) {
                var cell = document.createElement(index ? 'td' : 'th');
                if (!index) cell.scope = 'row';
                cell.textContent = value;
                if (index === 1 && row.available > 0) {
                    var link = document.createElement('a');
                    link.href = assetChartUrl(deployableUrl, 'category', row.id);
                    link.textContent = value;
                    link.setAttribute('aria-label', interpolate(copy.chart_view_category_deployable, {category: row.label}));
                    cell.replaceChildren(link);
                }
                tr.appendChild(cell);
            });
            table.appendChild(tr);
        });
        if (!assets.categories.length) { var emptyRow = table.insertRow(); var emptyCell = emptyRow.insertCell(); emptyCell.colSpan = 4; emptyCell.textContent = copy.chart_empty; }
        var utilisation = assets.total ? assets.deployed / assets.total * 100 : 0;
        window.StatsDashboardNumbers.set(document.getElementById('insight-utilisation-value'), utilisation, function (value) { return decimals.format(value) + '%'; });
        text('insight-utilisation-context', interpolate(copy.chart_checked_out, {deployed: numbers.format(assets.deployed), total: numbers.format(assets.total)}));
        var meter = document.getElementById('insight-utilisation-meter'); meter.value = utilisation;
        document.querySelector('.utilisation-arc')?.style.setProperty('--utilisation', utilisation);
        renderCosts();
    }
    async function load() {
        message.hidden = false; retry.hidden = true; message.textContent = root.dataset.loading; root.setAttribute('aria-busy', 'true');
        try {
            var response = await fetch(root.dataset.url, {credentials: 'same-origin', headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content}});
            if (!response.ok) throw new Error();
            var data = await response.json(); if (data.status !== 'success') throw new Error();
            render(data.payload); message.hidden = true;
        } catch (error) { message.textContent = copy.chart_error; retry.hidden = false; }
        finally { root.setAttribute('aria-busy', 'false'); }
    }
    retry.addEventListener('click', load);
    load();
})();
