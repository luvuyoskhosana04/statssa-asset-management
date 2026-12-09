@extends('layouts/default')

@section('title')
    {{ trans('presentation.checkin_page') }}
@stop

@section('content')
    @php
        $queueUrl = fn ($overrides = []) => route('assets.checkins.due', array_replace([
            'view' => $view, 'metric' => $metric, 'item' => $item, 'checkin' => $period,
        ], $overrides));
        $itemLabels = [
            'assets' => trans('general.assets'),
            'accessories' => trans('general.accessories'),
            'components' => trans('general.components'),
        ];
        $periodLabels = [
            'due' => trans('presentation.checkin_upcoming'),
            'overdue' => trans('presentation.checkin_overdue'),
            'undated' => trans('presentation.checkin_undated'),
        ];
        $costLabel = fn ($amount, $currency) => trim(\App\Helpers\Helper::currencyDisplayLabel($currency).' '.\App\Helpers\Helper::formatCurrencyOutput($amount));
        $range = $now->isSameDay($end)
            ? trans('presentation.checkin_today_range', ['date' => $now->translatedFormat('d M Y')])
            : trans('presentation.checkin_range', ['start' => $now->translatedFormat('d M Y'), 'end' => $end->translatedFormat('d M Y')]);
    @endphp

    <div class="checkin-workspace">
        <div class="checkin-heading">
            <p>{{ $range }} {{ trans('presentation.checkin_time_help') }}</p>
            <nav class="project-tabs" aria-label="{{ trans('presentation.checkin_page') }}">
                <a href="{{ $queueUrl(['view' => 'dashboard']) }}" @if ($view === 'dashboard') aria-current="page" @endif>{{ trans('general.dashboard') }}</a>
                <a href="{{ $queueUrl(['view' => 'list']) }}" @if ($view === 'list') aria-current="page" @endif>{{ trans('presentation.checkin_list') }}</a>
            </nav>
        </div>

        @if ($view === 'dashboard')
            <div class="checkin-summary">
                @foreach (['due', 'overdue'] as $status)
                    <section class="box box-default checkin-summary-card @if ($status === 'overdue') checkin-summary-overdue @endif">
                        <h2>{{ $periodLabels[$status] }}</h2>
                        <strong>{{ number_format($counts['assets'][$status]) }}</strong>
                        <span>{{ trans('general.assets') }}</span>
                        @foreach ($totals[$status] as $currency => $amount)
                            <span class="checkin-cost">{{ $costLabel($amount, $currency) }}</span>
                        @endforeach
                        <a href="{{ $queueUrl(['item' => 'assets', 'checkin' => $status]) }}#checkin-returns">{{ trans($status === 'due' ? 'presentation.checkin_review_upcoming' : 'presentation.attention_review_overdue') }}</a>
                    </section>
                @endforeach
                <section class="box box-default checkin-summary-card">
                    <h2>{{ trans('general.purchase_cost') }}</h2>
                    @forelse (array_unique(array_merge(array_keys($totals['due']), array_keys($totals['overdue']))) as $currency)
                        <strong>{{ $costLabel(($totals['due'][$currency] ?? 0) + ($totals['overdue'][$currency] ?? 0), $currency) }}</strong>
                    @empty
                        <strong>{{ trans('presentation.chart_no_recorded_value') }}</strong>
                    @endforelse
                    <span>{{ trans('presentation.checkin_asset_value') }}</span>
                </section>
                <div class="box box-default checkin-summary-card checkin-summary-placeholder" aria-hidden="true"></div>
            </div>

            <section class="box box-default checkin-age" aria-labelledby="checkin-age-title">
                <div class="checkin-heading">
                    <h2 id="checkin-age-title">{{ trans('presentation.checkin_age') }}</h2>
                    <nav class="project-tabs" aria-label="{{ trans('presentation.checkin_age') }}">
                        <a href="{{ $queueUrl(['metric' => 'count']) }}#checkin-age-title" @if ($metric === 'count') aria-current="page" @endif>{{ trans('presentation.checkin_count') }}</a>
                        <a href="{{ $queueUrl(['metric' => 'value']) }}#checkin-age-title" @if ($metric === 'value') aria-current="page" @endif>{{ trans('general.purchase_cost') }}</a>
                    </nav>
                </div>
                <div class="checkin-age-grid">
                    @foreach (['due', 'overdue'] as $status)
                        <div class="checkin-age-group checkin-age-{{ $status }}">
                            <h3>{{ trans('presentation.checkin_age_'.$status) }}</h3>
                            @php
                                $hasReturns = $counts['assets'][$status] > 0;
                                $currencies = $metric === 'count' ? [null] : array_keys($totals[$status]);
                                $bucketMetric = fn ($bucket, $currency) => $metric === 'count' ? $bucket[0] : ($bucket[1][$currency] ?? null);
                            @endphp
                            @if (!$hasReturns || $currencies === [])
                                <p>{{ trans($hasReturns ? 'presentation.chart_no_recorded_value' : 'presentation.checkin_age_empty_'.$status) }}</p>
                            @else
                                @foreach ($currencies as $currency)
                                    @php
                                        $bucketValues = array_filter(array_map(fn ($bucket) => $bucketMetric($bucket, $currency), $age[$status]),
                                            fn ($number) => $metric === 'count' ? $number > 0 : $number !== null);
                                        $allBuckets = [...array_values($age['due']), ...array_values($age['overdue'])];
                                        $scale = max(0, ...array_map(fn ($bucket) => $bucketMetric($bucket, $currency) ?? 0, $allBuckets));
                                    @endphp
                                    <dl class="checkin-bars">
                                        @foreach ($bucketValues as $label => $number)
                                            <div>
                                                <dt>{{ $label === 'today' ? trans('presentation.checkin_today') : trans('presentation.checkin_days', ['days' => $label]) }}</dt>
                                                <dd>
                                                    <span class="checkin-bar-track" aria-hidden="true"><i style="width:{{ $scale > 0 ? max(0, $number) / $scale * 100 : 0 }}%"></i></span>
                                                    <span class="checkin-bar-value">{{ $metric === 'count' ? number_format($number) : $costLabel($number, $currency) }}</span>
                                                </dd>
                                            </div>
                                        @endforeach
                                    </dl>
                                @endforeach
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="box box-default checkin-queue" id="checkin-returns" aria-labelledby="checkin-returns-title">
            <h2 id="checkin-returns-title">{{ trans('presentation.attention_returns') }}</h2>
            <header class="box-header checkin-queue-header">
                <div class="checkin-tab-groups">
                    <nav class="project-tabs" aria-label="{{ trans('presentation.checkin_item_type') }}">
                        @foreach ($counts as $type => $typeCounts)
                            <a href="{{ $queueUrl(['item' => $type, 'checkin' => $type === 'assets' && $period === 'undated' ? 'due' : $period]) }}#checkin-returns" @if ($type === $item) aria-current="page" @endif>
                                {{ $itemLabels[$type] }} <span class="badge">{{ array_sum($typeCounts) }}</span>
                            </a>
                        @endforeach
                    </nav>
                    <nav class="project-tabs checkin-period-tabs" aria-label="{{ trans('presentation.checkin_return_status') }}">
                        @foreach ($periods as $status)
                            <a href="{{ $queueUrl(['checkin' => $status]) }}#checkin-returns" @if ($status === $period) aria-current="page" @endif>
                                {{ $periodLabels[$status] }} <span class="badge">{{ $counts[$item][$status] }}</span>
                            </a>
                        @endforeach
                    </nav>
                </div>
            </header>

            @if ($item === 'assets')
                @php
                    $tableId = $period === 'due' ? 'dueAssetcheckinListing' : 'overdueAssetcheckinListing';
                    $toolbar = $period === 'due' ? 'dueAssetEdit' : 'overdueAssetEdit';
                    $columns = json_decode(\App\Presenters\AssetPresenter::dataTableLayout([], ['expected_checkin', 'purchase_cost', 'serial']), true);
                    foreach ($columns as &$column) {
                        if ($column['field'] === 'checkincheckout') {
                            $column['title'] = trans('presentation.checkin_action');
                        } elseif ($column['field'] === 'expected_checkin') {
                            $column['title'] = trans('presentation.checkin_expected');
                        }
                    }
                    unset($column);
                    if ($period === 'overdue') {
                        $expectedColumn = array_search('expected_checkin', array_column($columns, 'field'), true);
                        array_splice($columns, $expectedColumn + 1, 0, [[
                            'field' => 'days_overdue',
                            'title' => trans('presentation.checkin_days_overdue_column'),
                            'formatter' => 'checkinDaysOverdueFormatter',
                        ]]);
                    }
                @endphp
                @include('partials.asset-bulk-actions', [
                    'id_divname' => $toolbar.'Toolbar', 'id_formname' => $toolbar.'Form', 'id_button' => $toolbar.'Button',
                ])
                <table
                    id="{{ $tableId }}"
                    class="table table-striped snipe-table"
                    data-columns="{{ json_encode($columns) }}"
                    data-show-columns-search="true"
                    data-show-advanced-search="true"
                    data-cookie-id-table="{{ $tableId }}"
                    data-id-table="{{ $tableId }}"
                    data-side-pagination="server"
                    data-show-footer="true"
                    data-sort-order="asc"
                    data-sort-name="expected_checkin"
                    data-toolbar="#{{ $toolbar }}Toolbar"
                    data-bulk-button-id="#{{ $toolbar }}Button"
                    data-bulk-form-id="#{{ $toolbar }}Form"
                    data-url="{{ route('api.assets.list-upcoming', ['action' => 'checkins', 'upcoming_status' => $period, 'checkin_queue' => 1]) }}"
                    data-export-options="{{ json_encode(['fileName' => 'export-assets-'.$period.'-checkin-'.$now->toDateString(), 'ignoreColumn' => ['actions', 'image', 'change', 'checkbox', 'checkincheckout', 'icon']]) }}"
                ></table>
            @else
                @include('hardware.partials.checkin-assignments')
            @endif
        </section>
    </div>
@stop

@section('moar_scripts')
    @include('partials.bootstrap-table')
    <script nonce="{{ csrf_token() }}">
        function checkinDaysOverdueFormatter(_value, row) {
            const expected = row.expected_checkin?.datetime?.slice(0, 10);
            if (!expected) return '—';
            const today = @json($now->toDateString());
            const days = (Date.parse(today) - Date.parse(expected)) / 86400000;
            return Number.isFinite(days) ? Math.max(0, days) : '—';
        }

        if (location.hash === '#overdue' && !new URLSearchParams(location.search).has('checkin')) {
            const url = new URL(location.href);
            url.searchParams.set('checkin', 'overdue');
            url.hash = 'checkin-returns';
            location.replace(url);
        }
    </script>
@stop
