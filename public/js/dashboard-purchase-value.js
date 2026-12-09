(function () {
    'use strict';
    function buildLedger(rows, currency) {
        var months = new Map(), undated = {amount: 0, priced: 0}, total = 0, priced = 0;
        rows.filter(function (row) { return row.currency === currency; }).forEach(function (row) {
            var amount = Number(row.amount), count = Number(row.priced);
            total += amount; priced += count;
            var match = typeof row.period === 'string' && row.period.match(/^(\d{4})-(\d{2})-01$/);
            if (!match || Number(match[1]) < 1 || Number(match[2]) < 1 || Number(match[2]) > 12) { undated.amount += amount; undated.priced += count; return; }
            var entry = months.get(row.period) || {period: row.period, amount: 0, priced: 0};
            entry.amount += amount; entry.priced += count; months.set(row.period, entry);
        });
        return {total: total, priced: priced, undated: undated,
            entries: Array.from(months.values()).sort(function (a, b) { return b.period.localeCompare(a.period); })};
    }
    function yearBins(entries, year) {
        return Array.from({length: 12}, function (_, month) {
            var period = String(year) + '-' + String(month + 1).padStart(2, '0') + '-01';
            var matches = entries.filter(function (row) { return row.period === period; });
            return {period: period, amount: matches.reduce(function (sum, row) { return sum + row.amount; }, 0), priced: matches.reduce(function (sum, row) { return sum + row.priced; }, 0)};
        });
    }
    if (typeof module !== 'undefined' && module.exports) { module.exports = {buildLedger: buildLedger, yearBins: yearBins}; return; }
    function render(rows, currency, currencyLabel = currency) {
        var root = document.getElementById('dashboard-insights'), chart = document.getElementById('purchase-history-chart');
        if (!root || !chart) return;
        var copy = JSON.parse(root.dataset.copy), data = buildLedger(rows, currency), locale = document.documentElement.lang || 'en';
        var money = new Intl.NumberFormat(locale, {minimumFractionDigits: 2, maximumFractionDigits: 2});
        function amount(value) { return currencyLabel + ' ' + money.format(value); }
        function dateLabel(period, options) { var date = new Date(0); date.setFullYear(Number(period.slice(0, 4)), Number(period.slice(5, 7)) - 1, 1); date.setHours(12); return new Intl.DateTimeFormat(locale, options).format(date); }

        var latest = data.entries[0];
        document.getElementById('purchase-latest-value').textContent = latest ? dateLabel(latest.period, {month: 'short', year: 'numeric'}) : copy.chart_cost_undated_label;
        var year = latest?.period.slice(0, 4) || '';
        document.getElementById('purchase-history-year').textContent = year;
        chart.replaceChildren();
        if (year && window.StatsDashboardCharts) {
            window.StatsDashboardCharts.columns(chart, yearBins(data.entries, year).map(function (entry) {
                return {label: dateLabel(entry.period, {month: 'short'}), value: entry.amount};
            }), {format: amount});
        } else {
            chart.textContent = copy.chart_cost_no_dates;
        }
    }
    window.StatsPurchaseCost = {render: render};
})();
