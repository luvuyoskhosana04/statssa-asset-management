<div class="project-analytics" id="all-project-analytics">
    <div class="analytics-intro">
        <div><p class="analytics-eyebrow">{{ trans('projects.analytics_eyebrow') }}</p><h2>{{ trans('projects.analytics_heading') }}</h2><p class="help-block">{{ trans('projects.analytics_scope') }}</p></div>
    </div>
    <div class="dashboard-reference project-stat-group">
        <div class="rf-attention-panel">
            <div class="rf-grid rf-attention">
                @foreach ([
                    ['title', 'fieldset', $analytics['projects']],
                    ['assets', 'asset', $analytics['assets']],
                    ['accessories', 'accessories', $analytics['accessories']],
                ] as [$label, $icon, $value])
                    @continue($value === null)
                    @include('projects.partials.portfolio-stat', ['stat' => ['label' => trans('projects.'.$label), 'icon' => $icon, 'value' => number_format($value)]])
                @endforeach
                @include('projects.partials.portfolio-stat', ['stat' => [
                    'label' => trans('projects.analytics_total_value'),
                    'icon' => 'cost',
                    'currency' => Helper::currencyDisplayLabel($analytics['currency']),
                    'value' => number_format($analytics['value'] / 100, 2),
                    'help' => trans('projects.analytics_missing_cost').' · '.number_format($analytics['missing_costs']),
                ]])
                @include('projects.partials.portfolio-stat', ['stat' => [
                    'label' => trans('projects.stock_in_use'),
                    'icon' => 'checkedout',
                    'value' => ($analytics['assets'] ? round($analytics['stages']['issued'] / $analytics['assets'] * 100) : 0).'%',
                    'help' => trans('projects.stock_in_use_help', ['assigned' => number_format($analytics['stages']['issued']), 'total' => number_format($analytics['assets'])]),
                ]])
                @include('projects.partials.portfolio-stat', ['stat' => ['label' => trans('projects.overdue'), 'icon' => 'expiration', 'value' => number_format($analytics['overdue'])]])
            </div>
        </div>
    </div>
    <div class="project-portfolio-grid project-portfolio-pair">
        <section class="project-portfolio-card">
            <h3>{{ trans('projects.purchase_by_project') }}</h3>
            @include('projects.partials.portfolio-bars', ['chartRows' => $analytics['rows'], 'currency' => $analytics['currency'], 'metric' => 'value'])
        </section>
        <section class="project-portfolio-card">
            <h3>{{ trans('projects.analytics_risk') }}</h3>
            <p class="project-portfolio-total">{{ Helper::currencyDisplayLabel($analytics['currency']) }} {{ number_format($analytics['at_risk'] / 100, 2) }}</p>
            <p class="help-block">{{ trans('projects.analytics_risk_help') }}</p>
            @php $riskRows = collect($analytics['rows'])->filter(fn ($row) => $row['at_risk'] > 0)->sortByDesc('at_risk')->values()->all(); @endphp
            @if($riskRows)
                @include('projects.partials.portfolio-bars', ['chartRows' => $riskRows, 'currency' => $analytics['currency'], 'metric' => 'at_risk'])
            @else
                <p>{{ trans('projects.analytics_no_overdue') }}</p>
            @endif
        </section>
    </div>
    <div class="dashboard-reference project-stat-group project-stat-exceptions">
        <div class="rf-attention-panel">
            <div class="rf-grid rf-attention">
                @include('projects.partials.portfolio-stat', ['stat' => [
                    'label' => trans('projects.analytics_returns'),
                    'icon' => 'history',
                    'value' => number_format($analytics['pending_returns']),
                    'unit' => trans('projects.analytics_units'),
                    'help' => trans('projects.analytics_overdue', ['count' => number_format($analytics['overdue'])]),
                    'amount' => Helper::currencyDisplayLabel($analytics['currency']).' '.number_format($analytics['pending_return_value'] / 100, 2),
                ]])
                @php
                    $exceptionIcons = ['lost' => 'help', 'damaged' => 'warning', 'transit' => 'checkout-all'];
                @endphp
                @foreach ($analytics['exceptions'] as $signal => $count)
                    @include('projects.partials.portfolio-stat', ['stat' => [
                        'label' => trans('projects.analytics_'.$signal),
                        'icon' => $exceptionIcons[$signal] ?? 'warning',
                        'value' => number_format($count),
                        'amount' => Helper::currencyDisplayLabel($analytics['currency']).' '.number_format($analytics['exception_values'][$signal] / 100, 2),
                    ]])
                @endforeach
            </div>
        </div>
    </div>
    <div class="project-portfolio-grid project-breakdown-grid">
        <section class="project-portfolio-card">
            <h3>{{ trans('projects.analytics_where') }}</h3>
            @if ($analytics['projects'])
                <ul class="project-bar-list">
                    @foreach ($analytics['stages'] as $stage => $count)
                        <li><span>{{ trans('projects.analytics_stage_'.$stage) }}</span>
                            <span class="project-bar-track" aria-hidden="true"><i class="analytics-stage-{{ $stage }}" style="width:{{ $analytics['assets'] ? $count / $analytics['assets'] * 100 : 0 }}%"></i></span>
                            <strong>{{ number_format($count) }}</strong>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="help-block">{{ trans('projects.analytics_empty') }}</p>
            @endif
        </section>
        <section class="project-portfolio-card">
            <h3>{{ trans('projects.analytics_project_status') }}</h3>
            <ul class="project-breakdown-statuses">
                @foreach ($statuses as $status)
                    <li><a href="{{ route('projects.index', ['project_status' => $status] + \Illuminate\Support\Arr::only($filters, ['office'])) }}">{{ trans('projects.'.$status) }}</a><span>{{ number_format($analytics['project_statuses'][$status] ?? 0) }}</span></li>
                @endforeach
            </ul>
        </section>
    </div>
    <section class="project-portfolio-card">
        <h3>{{ trans('projects.portfolio_breakdown') }}</h3>
        <ul class="project-bar-list">
            @forelse ($analytics['recorded_statuses'] as $label => $count)
                <li><span>{{ $label }}</span>
                    <span class="project-bar-track" aria-hidden="true"><i class="analytics-stage-issued" style="width:{{ $count / $analytics['assets'] * 100 }}%"></i></span>
                    <strong>{{ number_format($count) }}</strong>
                </li>
            @empty
                <li>{{ trans('projects.directory_no_assets') }}</li>
            @endforelse
        </ul>
    </section>
    <p class="analytics-coverage">{{ trans('projects.analytics_coverage') }}</p>
</div>
