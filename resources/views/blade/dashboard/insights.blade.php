@props(['section'])
@if (Gate::allows('view', \App\Models\Asset::class) || Gate::allows('view', \App\Models\User::class) || \App\Support\LowStock::canView() || \App\Support\CheckoutAcknowledgements::canView())
@if ($section === 'summary')
    <div class="dashboard-section-heading">
        <h2>{{ trans('presentation.dashboard_operations') }}</h2>
        <p id="insight-summary-period"></p>
    </div>
    @if (Gate::allows('view', \App\Models\Asset::class) || Gate::allows('view', \App\Models\User::class) || \App\Support\CheckoutAcknowledgements::canView())
    <div class="row insight-summary-row">
        @can('view', \App\Models\Asset::class)
        <div class="col-sm-6 col-lg-3">
            <section class="box box-default insight-summary insight-returns" id="insight-returns" aria-labelledby="insight-returns-label insight-returns-headline">
                <div class="box-body">
                    <p class="insight-returns-label" id="insight-returns-label">{{ trans('presentation.attention_returns') }}</p>
                    <h3 id="insight-returns-headline"></h3>
                    <a id="insight-returns-due" class="insight-returns-due" hidden
                        aria-describedby="insight-summary-period"
                        href="{{ route('hardware.index', ['status_type' => 'ReturnsDue']) }}"></a>
                    <div data-alert-value="due_value"></div>
                </div>
                <div class="box-footer">
                    <a id="insight-review-overdue" class="insight-attention-action" hidden href="{{ route('hardware.index', ['status_type' => 'ReturnsOverdue']) }}">{{ trans('presentation.attention_review_overdue') }}</a>
                    <a id="insight-review-upcoming" class="insight-attention-action" aria-describedby="insight-summary-period" href="{{ route('hardware.index', ['status_type' => 'ReturnsDue']) }}">{{ trans('presentation.attention_returns_upcoming_link') }}</a>
                </div>
            </section>
        </div>
        <div class="col-sm-6 col-lg-3">
            <section class="box box-default insight-summary" aria-labelledby="insight-warranties-title" aria-describedby="insight-summary-period">
                <div class="box-body">
                    <div class="insight-summary-content">
                        <strong data-insight-value="warranties" class="insight-metric">...</strong>
                        <div class="insight-summary-details">
                            <h3 id="insight-warranties-title">{{ trans('presentation.chart_warranties') }}</h3>
                            <p data-attention-date="next_warranty_expiry" hidden>{{ trans('presentation.attention_next_warranty_expiry') }} <time></time></p>
                            <div data-alert-value="warranty_value"></div>
                        </div>
                    </div>
                </div>
                <div class="box-footer"><a class="insight-attention-action" href="{{ route('hardware.index', ['status_type' => 'ExpiringWarranties']) }}">{{ trans('presentation.chart_view_warranties') }}</a></div>
            </section>
        </div>
        @endcan
        @can('view', \App\Models\User::class)
        <div class="col-sm-6 col-lg-3">
            <section class="box box-default insight-summary" aria-labelledby="insight-offboarding-title" aria-describedby="insight-summary-period">
                <div class="box-body">
                    <div class="insight-summary-content">
                        <strong data-insight-value="offboarding" class="insight-metric">...</strong>
                        <div class="insight-summary-details">
                            <h3 id="insight-offboarding-title">{{ trans('presentation.chart_offboarding') }}</h3>
                            <p data-attention-date="next_offboarding_date" hidden>{{ trans('presentation.attention_next_offboarding_date') }} <time></time></p>
                        </div>
                    </div>
                </div>
                <div class="box-footer"><a class="insight-attention-action" href="{{ route('users.index', ['offboarding' => 'upcoming']) }}">{{ trans('presentation.chart_view_offboarding') }}</a></div>
            </section>
        </div>
        @endcan
        @if (\App\Support\CheckoutAcknowledgements::canView())
        <div class="col-sm-6 col-lg-3">
            <section class="box box-default insight-summary" aria-labelledby="insight-acknowledgements-title">
                <div class="box-body">
                    <div class="insight-summary-content">
                        <strong class="insight-metric" id="insight-acknowledgements-count" hidden></strong>
                        <div class="insight-summary-details">
                            <h3 id="insight-acknowledgements-title">{{ trans('presentation.attention_acknowledgements_title') }}</h3>
                            <p data-attention-date="oldest_acknowledgement_deadline" hidden>{{ trans('presentation.attention_oldest_acknowledgement_deadline') }} <time></time></p>
                            <p id="insight-acknowledgements-empty" hidden>{{ trans('presentation.attention_acknowledgements_empty') }}</p>
                        </div>
                    </div>
                </div>
                <div class="box-footer">
                    <a class="insight-attention-action" href="{{ route('reports/unaccepted_assets') }}">{{ trans('presentation.attention_review_acknowledgements') }}</a>
                </div>
            </section>
        </div>
        @endif
    </div>
    @endif
    <div class="insight-attention-row" id="insight-low-stock" hidden>
        <strong id="insight-low-stock-count"></strong>
        <a href="{{ route('dashboard.low-stock') }}">{{ trans('presentation.attention_review_low_stock') }} <span aria-hidden="true">→</span></a>
    </div>
@elseif ($section === 'overview')
@can('view', \App\Models\Asset::class)
<div class="dashboard-section-heading"><h2>{{ trans('presentation.dashboard_inventory') }}</h2><p>{{ trans('presentation.dashboard_inventory_help') }}</p></div>
<div class="row dashboard-row-eq insight-chart-grid dashboard-canvas">
    <div class="col-md-12 dashboard-status-panel"><x-dashboard.assets-by-status /></div>
    <div class="col-md-6 dashboard-utilisation-panel">
        <section class="box box-default insight-utilisation"><div class="box-header with-border"><h2 class="box-title">{{ trans('presentation.chart_utilisation') }}</h2></div><div class="box-body"><div class="utilisation-orbit"><svg viewBox="0 0 200 140" aria-hidden="true"><path class="utilisation-base" d="M20 120 A80 80 0 0 1 180 120"/><path class="utilisation-arc" d="M20 120 A80 80 0 0 1 180 120" pathLength="100"/></svg><strong class="insight-metric" id="insight-utilisation-value">...</strong></div><p id="insight-utilisation-context"></p><progress id="insight-utilisation-meter" max="100" value="0" aria-label="{{ trans('presentation.chart_utilisation') }}"></progress></div>
            <div class="box-footer"><a href="{{ route('hardware.index', ['status_type' => 'ActiveCheckedOut']) }}">{{ trans('presentation.chart_view_checked_out') }}</a></div>
        </section>
    </div>
</div>
@endcan
@elseif ($section === 'distribution')
@can('view', \App\Models\Asset::class)
<div class="row dashboard-row-eq insight-chart-grid dashboard-canvas">
    <div class="col-md-12 dashboard-canvas-heading">
        <div class="dashboard-section-heading">
            <h2>{{ trans('presentation.dashboard_nav_distribution') }}</h2>
            <p>{{ trans('presentation.dashboard_distribution_help') }}</p>
        </div>
    </div>
    <div class="col-md-6 dashboard-category-panel"><x-dashboard.comparison-chart chart="categories" :title="trans('presentation.chart_categories')" /></div>
    <div class="col-md-6 dashboard-location-panel"><x-dashboard.comparison-chart chart="locations" :title="trans('presentation.chart_locations')" /></div>
    <div class="col-md-6 dashboard-availability-panel">
        <section class="box box-default"><div class="box-header with-border"><h2 class="box-title">{{ trans('presentation.chart_deployable') }}</h2></div><div class="box-body"><div class="table-responsive"><table class="table insight-deployable"><thead><tr><th>{{ trans('general.category') }}</th><th>{{ trans('presentation.chart_available') }}</th><th>{{ trans('presentation.chart_total') }}</th><th>{{ trans('presentation.chart_share') }}</th></tr></thead><tbody id="insight-deployable-rows"></tbody></table></div></div>
            <div class="box-footer"><a id="insight-deployable-link" href="{{ route('hardware.index', ['status_type' => 'AvailableForDeployment']) }}">{{ trans('presentation.chart_view_deployable') }}</a></div>
        </section>
    </div>
</div>
@endcan
@elseif ($section === 'purchases')
@can('view', \App\Models\Asset::class)
<div class="row dashboard-row-eq insight-chart-grid dashboard-canvas">
    <div class="col-md-12 dashboard-canvas-heading"><div class="dashboard-section-heading"><h2>{{ trans('presentation.dashboard_nav_purchases') }}</h2><p>{{ trans('presentation.dashboard_financials_help') }}</p></div></div>
    <div class="col-md-12 dashboard-purchase-panel">
        <section class="box box-default insight-cost-summary"><div class="box-header with-border cost-overview-header"><h2 class="box-title">{{ trans('presentation.chart_purchase') }}</h2></div>
            <div class="box-body">
                <div class="purchase-studio"><div class="purchase-value-hero">
                    <div class="purchase-value-lead"><span class="purchase-value-eyebrow">{{ trans('presentation.chart_cost_recorded_value') }}</span><strong id="insight-cost-total" class="purchase-value-total">...</strong><p id="insight-priced-count"></p></div>
                    <div class="purchase-value-facts"><div><span>{{ trans('presentation.chart_cost_latest_month') }}</span><strong id="purchase-latest-value">...</strong></div></div>
                </div>
                <div class="purchase-history"><div class="purchase-history-heading"><h3>{{ trans('presentation.dashboard_purchase_activity') }}</h3><span id="purchase-history-year"></span></div><div id="purchase-history-chart"></div></div></div>
            </div></section>
    </div>
    <div class="col-md-6"><x-dashboard.comparison-chart chart="cost_location" :title="trans('presentation.chart_cost_location')" /></div>
    <div class="col-md-6"><x-dashboard.comparison-chart chart="cost_manufacturer" :title="trans('presentation.chart_cost_manufacturer')" /></div>
    @can('view', \App\Models\User::class)
    <div class="col-md-12"><x-dashboard.comparison-chart chart="cost_department" :title="trans('presentation.chart_cost_department')" /></div>
    @endcan
</div>
@endcan
@endif
@endif
