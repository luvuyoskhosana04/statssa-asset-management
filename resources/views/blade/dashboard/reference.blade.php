@props(['live' => null, 'showSample' => false])

@php
    $copy = trans('dashboard_reference');
    $tabs = $copy['tabs'];
    $tab = request()->query('tab');
    $tab = is_string($tab) && isset($tabs[$tab]) ? $tab : 'overview';
    $byValue = $tab === 'lifecycle' && request()->query('measure') === 'value';
    $timelineMode = match (request()->query('period')) {
        'monthly' => 'monthly',
        'annual' => 'annual',
        default => $live ? 'annual' : 'quarterly',
    };
    $timelineQuery = ['period' => $timelineMode];
    $previewUrl = fn ($page, $query = []) => route('home', ($live ? [] : ['design' => 'reference']) + ['tab' => $page] + $query);
    $currencyQuery = $live ? ['currency' => $live['currency']] : [];
    $assetUrl = fn ($query) => route('hardware.index', $query);
    $money = fn ($amount, $currencyLabel = null) => ($currencyLabel ?? $live['currency_label'] ?? 'R').' '.number_format($amount, $live ? 2 : 0);
    $percent = fn ($part, $whole) => $whole ? number_format(100 * $part / $whole).'%' : '0%';
    $categories = array_map(null, $copy['category_names'], [[380,55,25], [132,70,20], [59,22,7], [30,36,4], [11,31,6]]);
    $locations = [
        ['Gauteng / HO', [114,124,18]], ['KwaZulu-Natal', [90,21,9]], ['Limpopo', [88,9,8]], ['Eastern Cape', [81,14,7]],
        ['Western Cape', [69,10,6]], ['Mpumalanga', [60,8,4]], ['Free State', [44,12,4]], ['North West', [41,8,3]], ['Northern Cape', [25,8,3]],
    ];
    $totals = array_map(fn ($i) => array_sum(array_map(fn ($row) => $row[1][$i], $categories)), [0, 1, 2]);
    $received = array_sum($totals);
    $eligible = $totals[0] + $totals[1];
    $utilisation = $percent($totals[0], $eligible);
    $statusLegend = ['rf-deployed', 'rf-ready', 'rf-out'];
    $monthly = [61,63,65,67,69,71,73,74,72,75,77,76];
    $months = ['Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec','Jan','Feb','Mar'];
    $eol = $byValue ? [412000,125500,277000,314000,231000,452000,1498000,2971000] : [60,14,38,42,31,62,210,431];
    $past = 60;
    [$referencePast, $referenceReceived] = [$past, $received];
    $risk = [[62,371800],[47,305500],[34,221000],[9,58400]];
    $liveLinks = [
        route('assets.checkins.due', ['checkin' => 'overdue']),
        \App\Support\CheckoutAcknowledgements::canView() ? route('reports/unaccepted_assets') : null,
        Gate::any(['receive', 'update'], \App\Models\Asset::class) ? route('hardware.receive.index') : null,
        $assetUrl(['status_label' => 'In Transit']),
        $assetUrl(['status_type' => 'Undeployable']),
        \App\Support\LowStock::canView() ? route('dashboard.low-stock') : null,
    ];
    $availableFilter = ['status_type' => 'AvailableForDeployment'];
    $availabilityUrl = $assetUrl($availableFilter);
    $stockRows = $copy['stock_rows'];
    $stockTotal = 14;
    $stockSubtitle = $copy['stock_help'];
    $riskUnavailable = $copy['risk_unpriced'];
    $undated = 0;
    $sampleFiscalLabel = 'FY 2026/27';
    $fiscalLabel = $sampleFiscalLabel;
    $trendPoints = $monthly;
    $futureFrom = count($monthly);
    $timelineRows = [[$copy['eol_legend'][0], $eol[0], 'rf-out']];
    if (!$live && $tab === 'lifecycle') {
        if ($timelineMode === 'monthly') {
            $sampleMonths = $byValue ? [0, $eol[1], 100000, 127000, 50000, 58900] : [0, $eol[1], 13, 12, 13, 17];
            foreach ($sampleMonths as $index => $amount) {
                $month = \Illuminate\Support\Carbon::parse('2026-11-01')->addMonths($index);
                $timelineRows[] = [$month->translatedFormat('M Y'), $amount, 'rf-ready', $index === 5];
            }
            $timelineRows[] = [$copy['timeline_later'], array_sum(array_slice($eol, 1)) - array_sum($sampleMonths), 'rf-ready'];
        } elseif ($timelineMode === 'annual') {
            $timelineRows[] = ['2026', $eol[1], 'rf-ready'];
            $timelineRows[] = ['2027', array_sum(array_slice($eol, 2, 4)), 'rf-ready'];
            $timelineRows[] = ['2028', $eol[6], 'rf-ready'];
            $timelineRows[] = ['2029+', $eol[7], 'rf-ready'];
        } else {
            foreach (array_slice($copy['eol_periods'], 1) as $index => $label) {
                $timelineRows[] = [$label, $eol[$index + 1], $index < 4 ? 'rf-deployed' : 'rf-ready'];
            }
        }
    }
    $statusLabels = $copy['statuses'];
    $cards = $copy['cards'];
    if ($live) {
        $categories = $locations = [];
        foreach ($live['categories'] as $id => $group) {
            $categories[] = [$group['name'], array_values($group['counts']), $id];
        }
        $locationGroups = $live['locations'];
        if ($tab === 'distribution') {
            $emptyCounts = array_fill_keys(array_keys($live['totals']), 0);
            foreach (\App\Support\DashboardLocationProvinces::PROVINCES as $id => $name) {
                $locationGroups[$id] ??= ['name' => $name, 'counts' => $emptyCounts];
            }
        }
        foreach ($locationGroups as $id => $group) {
            $locations[] = [$group['name'], array_values($group['counts']), $id];
        }
        usort($categories, fn ($a, $b) => array_sum($b[1]) <=> array_sum($a[1]) ?: strnatcasecmp($a[0], $b[0]));
        usort($locations, fn ($a, $b) => array_sum($b[1]) <=> array_sum($a[1]) ?: strnatcasecmp($a[0], $b[0]));
        $totals = array_values($live['totals']);
        $statusLegend[] = 'rf-other';
        $statusLabels[] = $copy['other_status'];
        $received = array_sum($totals);
        $eligible = $totals[0] + $totals[1];
        $utilisation = $eligible ? $percent($totals[0], $eligible) : null;
        $monthIndex = ($live['now']->month + 8) % 12;
        $fiscalStart = $live['now']->month >= 4 ? $live['now']->year : $live['now']->year - 1;
        $fiscalLabel = 'FY '.$fiscalStart.'/'.substr((string) ($fiscalStart + 1), -2);
        $trendPoints = $eligible ? [$monthIndex => round(100 * $totals[0] / $eligible)] : [];
        $futureFrom = $monthIndex + 1;
        $stockRows = array_map(fn ($row) => [
            $row['name'], $copy['stock_type'][$row['type']], $row['locations'] ?: trans('presentation.chart_unspecified'), $row['remaining'], $row['min_amt'],
        ], $live['stock']);
        $stockTotal = $live['stock_total'];
        $stockSubtitle = $copy['stock_help'];
        $past = $live['past'];
        $undated = $live['undated'];
        $timelineRows = [];
        foreach ($live['periods'] as $id => [$label, $style]) {
            $period = $live['timeline'][$id];
            $amount = $byValue ? ($period['values'][$live['currency']] ?? ($period['count'] ? null : 0)) : $period['count'];
            $timelineRows[] = [$label, $amount, $style];
        }
        $risk = array_map(fn ($row) => [$row['count'], $row['values'][$live['currency']] ?? null], array_values($live['risks']));
        $attention = fn ($key) => implode(' · ', array_map(fn ($value, $code) => $money($value, Helper::currencyDisplayLabel($code)),
            array_values($live['attention_values'][$key]['values']), array_keys($live['attention_values'][$key]['values'])));
        $acks = $live['acknowledgements'];
        $cards[0] = [$cards[0][0], $live['counts']['overdue'], $copy['returns_current'], trim(trans('dashboard_reference.returns_due', ['count' => $live['counts']['due']]).' · '.$attention('overdue'), ' ·'), null, $cards[0][5]];
        $cards[1] = [$cards[1][0], $acks['pending'] ?? null, $copy['all_offices_context'], ($acks['has_deadline'] ?? false)
            ? trans('dashboard_reference.acknowledgements_overdue', ['count' => $acks['overdue']]) : ($acks ? $copy['acknowledgements_unset'] : ''), null, $cards[1][5]];
        $cards[2] = [$cards[2][0], $live['counts']['receipt'], $copy['receipt_current'], $attention('receipt'), null, $cards[2][5]];
        $cards[3] = [$cards[3][0], $live['counts']['transit'], $copy['transit_current'], '', null, $cards[3][5]];
        $cards[4] = [$cards[4][0], $live['totals']['out'], $copy['out_current'], $attention('out'), null, $cards[4][5]];
        $cards[5] = [$cards[5][0], $liveLinks[5] ? $stockTotal : null, $copy['stock_current'], $copy['all_offices_context'], null, $cards[5][5]];
        foreach ($cards as $index => $card) {
            $previous = $live['previous_attention'][$index] ?? null;
            $cards[$index][4] = $previous !== null && $card[1] !== null ? $card[1] - $previous : null;
        }
        $availableFilter = ['status_type' => 'Active', 'dashboard_inventory' => 'ready'];
        $availabilityUrl = $assetUrl($availableFilter);
        foreach ([2 => 'receipt', 3 => 'transit', 4 => 'out'] as $index => $filter) {
            $liveLinks[$index] = $assetUrl(['status_type' => 'Active', 'dashboard_inventory' => $filter]);
        }
    }

    $categoryIds = $tab === 'distribution' && ! $live
        ? \App\Models\Category::where('category_type', 'asset')->whereIn('name', $copy['category_names'])
            ->pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [mb_strtolower($name) => $id])
        : collect();
@endphp

<div class="dashboard-reference">
    <div class="rf-top">
        <p>@if ($live)
            {{ $live['now']->translatedFormat('D d M Y') }} · {{ $live['office'] ?? $copy['all_locations'] }}
        @else
            {{ $copy['context'] }} <span class="rf-sample">· {{ $copy['sample'] }}</span>
        @endif</p>
        <nav class="dashboard-jump-nav" aria-label="{{ trans('general.dashboard') }}">
            @foreach ($tabs as $id => $label)
                <a href="{{ $previewUrl($id) }}" @if ($tab === $id) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </div>
    @if ($live)
        <p class="rf-note">
            <a href="{{ route('home', ['design' => 'classic']) }}">{{ $copy['classic'] }}</a>
            @if ($showSample)<a href="{{ route('home', ['design' => 'reference']) }}">{{ $copy['preview'] }}</a>@endif
        </p>
    @endif

    @if ($tab === 'overview')
        @php
            $sampleAttention = $live && $showSample && request()->query('attention') === 'sample';
            $sampleComparisons = [];
            if ($live && $showSample && !$sampleAttention) {
                foreach ($cards as $index => $card) {
                    if ($card[1] !== null && $card[4] === null) {
                        $sampleComparisons[$index] = $copy['cards'][$index][4];
                    }
                }
            }
        @endphp
        <section class="rf-section rf-attention-panel" id="reference-attention" aria-labelledby="rf-attention-title">
            <div class="rf-card-heading">
                <h2 id="rf-attention-title">{{ $copy['attention'] }}</h2>
                @if ($live && $showSample)
                    <a href="{{ $previewUrl('overview', $sampleAttention ? [] : ['attention' => 'sample']) }}#reference-attention">
                        {{ $copy[$sampleAttention ? 'attention_show_current' : 'attention_show_sample'] }}
                    </a>
                @endif
            </div>
            <p>{{ $sampleAttention ? $copy['attention_sample_context'] : (!$live ? $copy['weekly'] : (($live['previous_attention'] ?? null)
                ? trans('dashboard_reference.attention_compared', ['date' => $live['now']->copy()->subWeek()->translatedFormat('d M Y')])
                : $copy['attention_no_history'])) }}
                @if ($sampleComparisons) · {{ $copy['attention_sample_comparisons'] }} @endif
            </p>
            @php
                $attentionIcons = [
                    'M3 12a9 9 0 1 1 2.6 6.4M3 12V6m0 6h6',
                    'M9 5H6a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V6a1 1 0 0 0-1-1h-3M9 3h6v4H9zM8.5 14l2.5 2.5 4.5-5',
                    'M4 7l2-3h12l2 3v13H4zM4 7h16m-8 2v7m-3-3 3 3 3-3',
                    'M3 6h12v11H9m-4 0H3V6m12 4h4l3 4v3h-3m-4 0h1M9 17a2 2 0 1 1-4 0 2 2 0 0 1 4 0Zm11 0a2 2 0 1 1-4 0 2 2 0 0 1 4 0Z',
                    'M3 7h18v13H3zM8 7V4h8v3M3 12h18m-11 0v2h4v-2',
                    'M3 4h7v7H3zM14 4h7v7h-7zM3 15h7v6H3zm11 0h7m-7 5h4',
                ];
            @endphp
            <div class="rf-grid rf-attention">
                @foreach ($sampleAttention ? $copy['cards'] : $cards as [$label, $count, $context, $detail, $change, $action])
                    @continue($count === null)
                    @php
                        $sampleChange = $sampleComparisons[$loop->index] ?? null;
                        $change ??= $sampleChange;
                        $showSampleReceiptCount = $loop->index === 2 && $count === 0 && $sampleChange !== null;
                    @endphp
                    <article class="rf-card">
                        <div class="rf-attention-body">
                            <div class="rf-attention-heading">
                                <h3>{{ $label }}</h3>
                                <svg class="rf-attention-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                    <path d="{{ $attentionIcons[$loop->index] }}" />
                                </svg>
                            </div>
                            <div class="rf-attention-metric">
                                <strong class="rf-metric">{{ $showSampleReceiptCount ? $copy['cards'][2][1] : $count }}</strong>
                                <span @class(['rf-change', 'rf-increase' => $change > 0, 'rf-neutral' => $change === null || $change === 0])>
                                    @if ($change > 0 || $change < 0)
                                        {{ trans('dashboard_reference.'.($change > 0 ? 'more' : 'fewer'), ['count' => number_format(abs($change))]) }}
                                        <span aria-hidden="true">{{ $change > 0 ? '▲' : '▼' }}</span>
                                        @if ($sampleChange !== null) · {{ $copy['attention_sample_badge'] }} @endif
                                    @else
                                        {{ $copy[$change === 0 ? 'attention_unchanged' : 'attention_no_baseline'] }}
                                    @endif
                                </span>
                            </div>
                            <p>{{ $showSampleReceiptCount ? trans('dashboard_reference.receipt_sample_count', ['count' => $count]) : $context }}@if ($detail !== '')<br>{{ $detail }}@endif</p>
                        </div>
                        <div class="rf-card-footer">
                            @if ($liveLinks[$loop->index])
                                <a href="{{ $liveLinks[$loop->index] }}">{{ $action }} <span aria-hidden="true">↗</span></a>
                            @else
                                <span>{{ $copy['permission'] }}</span>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
        <section class="rf-section">
            <h2>{{ $copy['inventory'] }}</h2><p>{{ $copy['inventory_help'] }}</p>
            <div class="rf-grid rf-overview">
                <article class="rf-card rf-pad">
                    <h3>{{ trans('general.assets_by_status') }}</h3>
                    <p class="rf-kpi"><strong>{{ $received }}</strong> {{ $copy['received'] }}</p>
                    @if ($received)
                        @include('blade.dashboard.status-bar-chart', [
                            'chartLabel' => $copy['status_chart_label'],
                            'chartColumns' => [trans('general.status'), $copy['count'], $copy['status_share']],
                            'compactAxis' => false,
                            'chartRows' => array_map(fn ($index, $count) => [
                                $statusLabels[$index], $count, number_format($count), $percent($count, $received),
                                trans('dashboard_reference.status_point_detail', ['count' => number_format($count), 'share' => $percent($count, $received)]),
                            ], array_keys($totals), $totals),
                        ])
                    @else
                        <p class="rf-note">{{ $copy['empty_groups'] }}</p>
                    @endif
                    @if ($live && $totals[3])<p class="rf-note">{{ $copy['other_status_help'] }}</p>@endif
                </article>
                <article class="rf-card rf-pad rf-utilisation-summary">
                    @php
                        $gaugeDeployed = $live ? $live['deployed_for_gauge'] : $totals[0];
                        $gaugeEligible = $gaugeDeployed + $totals[1];
                    @endphp
                    <div>
                        <h3>{{ $copy['utilisation_heading'] }}</h3>
                        <p>{{ $copy['utilisation_gauge_scope'] }}</p>
                    </div>
                    <div class="rf-utilisation-body">
                        @if ($gaugeEligible)
                            @include('blade.dashboard.segmented-gauge', [
                                'gaugeId' => 'rf-utilisation',
                                'gaugeLabel' => $copy['utilisation_heading'],
                                'gaugeValue' => $percent($gaugeDeployed, $gaugeEligible),
                                'gaugeShare' => $gaugeDeployed / $gaugeEligible,
                                'gaugeHelp' => $copy['utilisation_gauge_help'],
                                'gaugeTooltipOnHover' => false,
                                'gaugeCaption' => trans('dashboard_reference.gauge_detail', ['deployed' => number_format($gaugeDeployed), 'eligible' => number_format($gaugeEligible)]),
                            ])
                        @else
                            <p>{{ $copy['no_eligible'] }}</p>
                        @endif
                        @unless ($live)<p class="rf-note">{{ $copy['utilisation_week'] }}</p>@endunless
                    </div>
                </article>
            </div>
        </section>
        @if (!$live || $liveLinks[5])
        <section class="rf-section">
            <h2>{{ $copy['stock'] }}</h2><p>{{ $stockSubtitle }}</p>
            <div class="rf-card rf-pad">
                <div class="rf-card-heading"><strong id="rf-stock-caption">{{ trans('dashboard_reference.stock_sort', ['count' => $stockTotal]) }}</strong>
                    @if ($liveLinks[5])<a href="{{ $liveLinks[5] }}">{{ $copy['stock_link'] }} <span aria-hidden="true">↗</span></a>@endif
                </div>
                @if ($live)<p class="rf-note">{{ $copy['inventory_scope'] }}</p>@endif
                @if ($stockRows)
                <div class="rf-scroll rf-dashboard-table-scroll" tabindex="0" role="region" aria-labelledby="rf-stock-caption"><table class="table table-striped rf-dashboard-table rf-stock" aria-labelledby="rf-stock-caption">
                    <thead><tr>@foreach ($copy['stock_columns'] as $heading)<th scope="col">{{ $heading }}</th>@endforeach</tr></thead>
                    <tbody>@foreach ($stockRows as [$item, $type, $location, $count, $min])
                        <tr>
                            <th scope="row">{{ $item }}</th>
                            <td>{{ $type }}</td>
                            <td>{{ $location }}</td>
                            <td>{{ number_format($count) }}</td>
                            <td>{{ number_format($min) }}</td>
                            <td><span class="rf-stock-shortfall">{{ number_format(max(0, $min - $count)) }}</span></td>
                            <td><div class="rf-stock-ratio">
                                <div class="rf-track" aria-hidden="true"><span style="--fraction:{{ max(0, min(100, 100 * $count / max(1, $min))) }}%"></span></div>
                                <span>{{ $percent($count, $min) }}</span>
                            </div></td>
                        </tr>
                    @endforeach</tbody>
                </table></div>
                @if (count($stockRows) < $stockTotal)
                    <p class="rf-note">{{ trans('dashboard_reference.stock_preview', ['shown' => count($stockRows), 'total' => $stockTotal]) }}</p>
                @endif
                @else
                    <p>{{ $copy['empty_stock'] }}</p>
                @endif
            </div>
        </section>
        @endif

    @elseif ($tab === 'utilisation')
        @php
            $sampleTrend = !$live || ($showSample && request()->query('trend') === 'sample');
            $trendFiscalLabel = $sampleTrend ? $sampleFiscalLabel : $fiscalLabel;
        @endphp
        <section class="rf-section">
            <h2>{{ $tabs['utilisation'] }}</h2><p>{{ $copy['utilisation_basis'] }}</p>
            <div class="rf-card rf-pad" id="reference-utilisation-trend">
                <div class="rf-card-heading">
                    <div>
                        <h3>{{ $copy['utilisation_trend_heading'] }}</h3>
                        <p class="rf-kpi">@if ($live && $sampleTrend)<small class="rf-utilisation-current">{{ $copy['current_snapshot'] }}</small>@endif<strong>{{ $utilisation ?? '–' }}</strong> {{ $totals[0] }} {{ strtolower($copy['statuses'][0]) }} · {{ $totals[1] }} {{ strtolower($copy['statuses'][1]) }}</p>
                    </div>
                    <div class="rf-utilisation-mode">
                        <span class="rf-period">{{ $trendFiscalLabel }}@if ($sampleTrend) · {{ $copy['sample'] }}@endif</span>
                        @if ($live && $showSample)
                            <a href="{{ $previewUrl($tab, $sampleTrend ? [] : ['trend' => 'sample']) }}#reference-utilisation-trend">{{ $sampleTrend ? $copy['utilisation_show_current'] : $copy['utilisation_show_sample'] }}</a>
                        @endif
                    </div>
                </div>
                @php
                    $utilisationRows = [];
                    foreach ($months as $index => $month) {
                        $value = $sampleTrend ? $monthly[$index] : ($trendPoints[$index] ?? null);
                        $utilisationRows[] = [$month, $value, $month, '', $value === null ? '' : $value.'%'];
                    }
                @endphp
                @include('blade.dashboard.status-area-chart', [
                    'chartId' => 'reference-utilisation',
                    'chartLabel' => $copy['utilisation_trend_heading'].' · '.$trendFiscalLabel.($sampleTrend ? ' · '.$copy['sample'] : ''),
                    'chartRows' => $utilisationRows,
                    'percentageAxis' => true,
                    'futureFrom' => $sampleTrend ? null : $futureFrom,
                    'futureLabel' => $copy['future'],
                ])
                <p class="rf-note">{{ $sampleTrend ? $copy['utilisation_sample_context'] : ($eligible ? $copy['current_snapshot'].' · '.$copy['no_history'] : $copy['no_eligible'].' '.$copy['no_history']) }}</p>
            </div>
        </section>

    @elseif ($tab === 'distribution')
        @php
            $distributionPeak = max(1, ...array_map(fn ($row) => array_sum($row[1]), [...$categories, ...$locations]));
            $distributionStep = max(1, (int) ceil($distributionPeak / 20) * 5);
            $distributionMax = 4 * $distributionStep;
            $canViewAssets = Gate::allows('view', \App\Models\Asset::class);
            $distributionLayout = request()->query('layout') === 'narrow' ? ['layout' => 'narrow'] : [];
        @endphp
        <section class="rf-section rf-distribution" data-distribution @if ($distributionLayout) data-distribution-layout="narrow" @endif>
            <h2>{{ $tabs[$tab] }}</h2>
            <p>{{ $copy['distribution_help'] }}</p>
            <div class="rf-distribution-panel">
                <ul class="rf-legend rf-distribution-legend" aria-label="{{ $copy['distribution_status'] }}">
                    @foreach ($statusLabels as $i => $status)
                        <li><button type="button" data-distribution-status="{{ $i }}" aria-pressed="{{ $i === 1 ? 'true' : 'false' }}">
                            <i class="{{ $statusLegend[$i] }}" aria-hidden="true"></i>{{ $status }}
                        </button></li>
                    @endforeach
                </ul>
                <div class="rf-grid rf-distribution-grid">
                    @foreach ([[$copy['assets_category'], $categories, false], [$copy['assets_location'], $locations, true]] as [$heading, $groups, $isLocation])
                        <article class="rf-card rf-pad rf-distribution-chart" @if ($isLocation) id="reference-distribution-locations" @endif>
                            <div class="rf-card-heading"><h3>{{ $heading }}</h3></div>
                            <ul class="rf-distribution-rows" aria-label="{{ $heading }}">
                                @forelse ($groups as $row)
                                    @php
                                        [$name, $values] = $row;
                                        $total = array_sum($values);
                                        $detailId = 'rf-distribution-detail-'.($isLocation ? 'location-' : 'category-').$loop->index;
                                        $detailLabel = trans('dashboard_reference.distribution_detail', ['name' => $name, 'total' => number_format($total)]);
                                    @endphp
                                    <li class="rf-distribution-row">
                                        <span class="rf-distribution-name">
                                            @if ($live && $canViewAssets)
                                                <a href="{{ $assetUrl(['status_type' => 'Active', 'dashboard_inventory' => 'received', 'chart_group' => $isLocation ? 'province' : 'category', 'chart_value' => $row[2]]) }}">{{ $name }}</a>
                                            @else
                                                {{ $name }}
                                            @endif
                                        </span>
                                        <button type="button" class="rf-distribution-bar" aria-label="{{ $detailLabel }}"
                                            aria-expanded="false" aria-controls="{{ $detailId }}" aria-describedby="{{ $detailId }}">
                                            <span class="rf-distribution-track" aria-hidden="true">
                                                <span class="rf-distribution-total" style="--total-fraction:{{ 100 * $total / $distributionMax }}%">
                                                    @foreach ($values as $i => $count)
                                                        <span @class(['rf-distribution-fill', $statusLegend[$i], 'is-active' => $i === 1])
                                                            data-distribution-segment="{{ $i }}" style="--fraction:{{ $total ? 100 * $count / $total : 0 }}%"></span>
                                                    @endforeach
                                                </span>
                                            </span>
                                            <strong aria-hidden="true">{{ number_format($total) }}</strong>
                                        </button>
                                        <div class="rf-distribution-tooltip" id="{{ $detailId }}" role="tooltip" hidden>
                                            <div><strong>{{ $name }}</strong><strong>{{ $copy['distribution_total'] }} {{ number_format($total) }}</strong></div>
                                            <dl>
                                                @foreach ($values as $i => $count)
                                                    <dt><i class="{{ $statusLegend[$i] }}" aria-hidden="true"></i>{{ $statusLabels[$i] }}</dt><dd>{{ number_format($count) }}</dd>
                                                @endforeach
                                            </dl>
                                        </div>
                                    </li>
                                @empty
                                    <li>{{ $copy['empty_groups'] }}</li>
                                @endforelse
                            </ul>
                            @if ($groups)
                                <div class="rf-distribution-scale">
                                    <div>
                                        @foreach (range(0, 4) as $tick)<span>{{ \Illuminate\Support\Number::abbreviate($tick * $distributionStep, maxPrecision: 1) }}</span>@endforeach
                                    </div>
                                    <span>{{ $copy['distribution_scale'] }}</span>
                                </div>
                            @endif
                        </article>
                    @endforeach
                </div>
                @if ($categories || $locations)
                    <ul class="rf-legend rf-distribution-key">
                        <li><i class="{{ $statusLegend[1] }}" data-distribution-swatch aria-hidden="true"></i><span data-distribution-current>{{ $statusLabels[1] }}</span></li>
                        <li><i class="rf-distribution-total-swatch" aria-hidden="true"></i>{{ $copy['distribution_total_assets'] }}</li>
                    </ul>
                @endif
            </div>
            <article class="rf-card rf-pad rf-table-card rf-distribution-table">
                <div class="rf-card-heading"><h3 id="rf-deployable-title">{{ $copy['deployable'] }}</h3>@if ($canViewAssets)<a href="{{ $availabilityUrl }}">{{ $copy['available_link'] }} <span aria-hidden="true">↗</span></a>@endif</div>
                <div class="rf-scroll rf-dashboard-table-scroll" tabindex="0" role="region" aria-labelledby="rf-deployable-title"><table class="table table-striped rf-dashboard-table" aria-labelledby="rf-deployable-title">
                    <thead><tr>@foreach ($copy['distribution_columns'] as $heading)<th scope="col">{{ $heading }}</th>@endforeach</tr></thead>
                    <tbody>@foreach ($categories as $row)
                        @php
                            [$name, $values] = $row;
                            $categoryId = $live ? $row[2] : $categoryIds->get(mb_strtolower($name));
                        @endphp
                        <tr><th scope="row">
                            @if ($canViewAssets && $categoryId !== null && $values[1] > 0)
                                <a href="{{ $assetUrl($availableFilter + ['chart_group' => 'category', 'chart_value' => $categoryId]) }}">{{ $name }}</a>
                            @else
                                {{ $name }}
                            @endif
                        </th><td><strong>{{ $values[1] }}</strong></td><td>{{ array_sum($values) }}</td><td>{{ $percent($values[1], array_sum($values)) }}</td></tr>
                    @endforeach</tbody>
                    <tfoot><tr><th scope="row">{{ $copy['all_categories'] }}</th><td>{{ $totals[1] }}</td><td>{{ $received }}</td><td>{{ $percent($totals[1], $received) }}</td></tr></tfoot>
                </table></div>
            </article>
        </section>

    @else
        <section class="rf-section">
            @php
                $currencyQuery += $live ? ['dashboard_warranty_months' => $live['warranty_months']] : [];
                $samplePlanning = !$live || ($showSample && request()->query('planning') === 'sample');
                $planningView = $timelineQuery + $currencyQuery + ($byValue ? ['measure' => 'value'] : []);
                $currencyQuery += $live && $samplePlanning ? ['planning' => 'sample'] : [];
                $pastCurrentOnly = request()->query('past_eol_view') === 'current';
                if ($live && $showSample && $pastCurrentOnly && !$samplePlanning) {
                    $currencyQuery += ['past_eol_view' => 'current'];
                }
            @endphp
            <div class="rf-card-heading">
                <h2>{{ $tabs[$tab] }}</h2>
                @if (!$live || $showSample)
                    <a href="{{ route('home', ($live ? ['design' => 'reference'] : []) + ['tab' => 'lifecycle']) }}">{{ $copy[$live ? 'lifecycle_show_sample' : 'attention_show_current'] }}</a>
                @endif
            </div>
            <p>{{ $copy['lifecycle_help'] }}</p>
            @if ($live && count($live['currencies']) > 1)
                <nav class="rf-segments rf-currencies" aria-label="{{ $copy['value_currency'] }}">
                    @foreach ($live['currencies'] as $code)
                        <a href="{{ $previewUrl('lifecycle', ['currency' => $code, 'measure' => $byValue ? 'value' : 'count'] + $timelineQuery + $currencyQuery) }}"
                            @if ($code === $live['currency']) aria-current="true" @endif>{{ $code }}</a>
                    @endforeach
                </nav>
            @endif
            <div class="rf-grid rf-lifecycle">
                <article class="rf-card rf-pad" id="reference-eol-timeline">
                    <div class="rf-card-heading rf-timeline-header">
                        <h3 id="rf-timeline-title">{{ $copy['timeline'] }}</h3>
                        <div class="rf-timeline-controls">
                            <nav class="dashboard-jump-nav" aria-label="{{ $copy['timeline_measure'] }}">
                                <a href="{{ $previewUrl('lifecycle', $timelineQuery + $currencyQuery) }}#reference-eol-timeline" @if (!$byValue) aria-current="page" @endif>{{ $copy['count'] }}</a>
                                <a href="{{ $previewUrl('lifecycle', ['measure' => 'value'] + $timelineQuery + $currencyQuery) }}#reference-eol-timeline" @if ($byValue) aria-current="page" @endif>{{ $copy['value'] }}</a>
                            </nav>
                            <button type="button" class="rf-timeline-expand" hidden aria-label="{{ $copy['timeline_expand'] }}"
                                aria-haspopup="dialog" aria-controls="rf-timeline-dialog" data-close-label="{{ $copy['timeline_close'] }}">
                                <i class="fa-solid fa-up-right-and-down-left-from-center" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                    <div class="rf-card-heading rf-timeline-context">
                        <p class="rf-note">{{ $copy['timeline_'.$timelineMode.'_range'] }} · {{ $byValue ? ($live['currency'] ?? 'ZAR') : trans('general.assets') }}</p>
                        <details class="rf-timeline-period-menu">
                            <summary>{{ $copy['timeline_period'] }} · {{ $copy['timeline_'.$timelineMode] }}</summary>
                            <nav aria-label="{{ $copy['timeline_period'] }}">
                                @foreach ($live ? ['monthly', 'annual'] : ['quarterly', 'monthly', 'annual'] as $period)
                                    <a href="{{ $previewUrl('lifecycle', ['period' => $period, 'measure' => $byValue ? 'value' : 'count'] + $currencyQuery) }}#reference-eol-timeline" @if ($timelineMode === $period) aria-current="page" @endif>{{ $copy['timeline_'.$period] }}</a>
                                @endforeach
                            </nav>
                        </details>
                    </div>
                    @php
                        $timelinePeak = max(0, ...array_column($timelineRows, 1));
                        $step = max(1, $timelinePeak / 4);
                        $magnitude = 10 ** floor(log10($step));
                        $step = ceil($step / $magnitude) * $magnitude;
                    @endphp
                    <div class="rf-scroll" tabindex="0" role="region" aria-label="{{ $copy['timeline'] }}">
                        <div class="rf-timeline-plot rf-lifecycle-plot">
                            <div class="rf-timeline-grid" aria-hidden="true">
                                @foreach ([4, 3, 2, 1, 0] as $tick)
                                    <div style="--tick:{{ 25 * $tick }}%"><span>{{ \Illuminate\Support\Number::abbreviate($step * $tick, maxPrecision: 1) }}</span></div>
                                @endforeach
                            </div>
                            <ul class="rf-columns">
                                @foreach ($timelineRows as $row)
                                    @php
                                        [$label, $amount, $style] = $row;
                                        $featured = $row[3] ?? false;
                                        $amountText = $amount === null ? $riskUnavailable : ($byValue ? $money($amount) : number_format($amount));
                                        $detail = $label.' · '.$amountText;
                                        $badge = $featured && $byValue ? '+17.8%' : $detail;
                                    @endphp
                                    <li style="--fraction:{{ 100 * max(0, $amount ?? 0) / (4 * $step) }}%">
                                        <button type="button" class="rf-timeline-period" aria-pressed="{{ $featured ? 'true' : 'false' }}"
                                            aria-label="{{ $detail }}{{ $featured && $byValue ? ' · '.$copy['timeline_sample_delta'] : '' }}">
                                            <span class="rf-timeline-column" aria-hidden="true">
                                                <strong class="rf-timeline-value">{{ $amount === null ? '–' : \Illuminate\Support\Number::abbreviate($amount, maxPrecision: 1) }}</strong>
                                                @if ($amount > 0)<span class="rf-timeline-bar {{ $style }}"></span>@endif
                                                <span class="rf-timeline-marker"></span>
                                                <span class="rf-timeline-badge">{{ $badge }}</span>
                                                <span class="rf-timeline-tip">{{ $detail }}</span>
                                            </span>
                                            <span aria-hidden="true">{{ $label }}</span>
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                    <ul class="rf-legend rf-timeline-legend">
                        <li><i class="rf-out" aria-hidden="true"></i>{{ $copy['eol_legend'][0] }}</li>
                        @if ($timelineMode === 'quarterly')
                            <li><i class="rf-deployed" aria-hidden="true"></i>{{ $copy['eol_legend'][1] }}</li>
                            <li><i class="rf-ready" aria-hidden="true"></i>{{ $copy['eol_legend'][2] }}</li>
                        @else
                            <li><i class="rf-ready" aria-hidden="true"></i>{{ $copy['timeline_upcoming'] }}</li>
                        @endif
                    </ul>
                    @if (!$live && $timelineMode === 'monthly' && $byValue)<p class="rf-note">{{ $copy['timeline_sample_delta'] }}</p>@endif
                </article>
                <dialog class="rf-timeline-dialog" id="rf-timeline-dialog" aria-labelledby="rf-timeline-title"></dialog>
                @include('blade.dashboard.value-at-risk')
            </div>
            @php
                $showPastSample = !$samplePlanning && $showSample && !$pastCurrentOnly && $past === 0;
                [$planningPast, $planningReceived, $planningUndated] = $samplePlanning || $showPastSample
                    ? [$referencePast, $referenceReceived, 0] : [$past, $received, $undated];
                $planningShare = $planningReceived ? $planningPast / $planningReceived : 0;
                $planningNotPast = $planningReceived - $planningPast - $planningUndated;
                $planningCountText = trans('dashboard_reference.past_total', ['past' => $planningPast, 'total' => $planningReceived]);
            @endphp
            @if ($live && $showSample)
                <div class="rf-card-heading rf-planning-mode" id="reference-planning">
                    @if ($samplePlanning)<span class="rf-sample">{{ $copy['planning_sample_context'] }}</span>@endif
                    <a href="{{ $previewUrl('lifecycle', $planningView + ($samplePlanning ? ['past_eol_view' => 'current'] : ['planning' => 'sample'])) }}#reference-planning">
                        {{ $copy[$samplePlanning ? 'attention_show_current' : 'planning_show_sample'] }}
                    </a>
                </div>
            @endif
            <div class="rf-grid rf-lifecycle rf-planning-grid">
            <article class="rf-card rf-pad" id="reference-past-eol">
                <div class="rf-card-heading"><h3>{{ $copy['past_eol'] }}</h3><a href="{{ $assetUrl(['status_type' => 'Active', 'past_eol' => 1] + ($live ? ['dashboard_inventory' => 'received'] : [])) }}">{{ $copy['past_link'] }} <span aria-hidden="true">↗</span>@if ($samplePlanning || $showPastSample)<span class="sr-only"> ({{ $copy['current'] }})</span>@endif</a></div>
                @if ($showPastSample)
                    <p class="rf-note">
                        <strong class="rf-sample">{{ $copy['sample'] }}</strong> · {{ trans('dashboard_reference.past_current_summary', ['past' => $past, 'total' => $received]) }}
                        <a href="{{ $previewUrl('lifecycle', $planningView + ['past_eol_view' => 'current']) }}#reference-past-eol">{{ $copy['attention_show_current'] }}</a>
                    </p>
                @endif
                <div class="rf-eol">
                    @include('blade.dashboard.segmented-gauge', [
                        'gaugeId' => 'rf-past-eol',
                        'gaugeLabel' => $copy['eol_legend'][0],
                        'gaugeValue' => number_format(100 * $planningShare, 1).'%',
                        'gaugeShare' => $planningShare,
                        'gaugeHelp' => (($samplePlanning || $showPastSample) ? $copy['sample'].' · ' : '').$planningCountText.' · '.$copy['past_context'],
                        'gaugeCaption' => $copy['eol_legend'][0],
                    ])
                    <div><p class="rf-kpi"><strong>{{ $planningCountText }}</strong></p><p>{{ $copy['past_context'] }}</p>
                        <dl class="rf-status-list"><div><dt><i class="rf-past" aria-hidden="true"></i>{{ $copy['eol_legend'][0] }}</dt><dd>{{ $planningPast }} <span>{{ number_format(100 * $planningShare, 1) }}%</span></dd></div>
                            <div><dt><i class="rf-remaining" aria-hidden="true"></i>{{ $copy['not_past'] }}</dt><dd>{{ $planningNotPast }} <span>{{ number_format($planningReceived ? 100 * $planningNotPast / $planningReceived : 0, 1) }}%</span></dd></div>
                            @if ($planningUndated)<div><dt><i class="rf-other" aria-hidden="true"></i>{{ $copy['eol_undated'] }}</dt><dd>{{ $planningUndated }} <span>{{ number_format(100 * $planningUndated / $planningReceived, 1) }}%</span></dd></div>@endif
                        </dl>
                    </div>
                </div>
            </article>
            @include('blade.dashboard.warranty-expiry')
            </div>
        </section>
    @endif
</div>
