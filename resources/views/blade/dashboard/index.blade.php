@if (Gate::allows('view', \App\Models\Asset::class) || Gate::allows('view', \App\Models\User::class) || \App\Support\LowStock::canView() || \App\Support\CheckoutAcknowledgements::canView())
<div id="dashboard-insights" data-url="{{ route('api.dashboard.insights') }}" data-loading="{{ trans('general.loading') }}" data-asset-url="{{ route('hardware.index') }}" data-ready="{{ trans('general.ready_to_deploy') }}" data-deployed="{{ trans('general.deployed') }}" data-pending="{{ trans('general.pending') }}"
     data-repair="{{ trans('presentation.chart_status_repair') }}" data-broken="{{ trans('presentation.chart_status_broken') }}" data-lost="{{ trans('projects.analytics_lost') }}"
     data-copy="{{ json_encode(collect(['chart_alert_currencies', 'chart_alert_value', 'chart_alert_unpriced', 'chart_alert_unpriced_one', 'chart_no_recorded_value', 'chart_active_assets', 'chart_office_asset_count', 'chart_office_one_asset', 'chart_office_view_assets', 'chart_offices_unmapped', 'chart_location_province', 'chart_room_search', 'chart_all_provinces', 'chart_all_districts', 'chart_location_room_view', 'chart_location_district_view', 'chart_location_view', 'chart_location_room_empty', 'chart_location_district_empty', 'chart_view_room_assets', 'location_kind_district', 'location_kind_room', 'chart_cost_composition', 'chart_other_statuses', 'chart_open_group', 'chart_archived_assets', 'chart_no_active_assets', 'chart_cost_calendar_context', 'chart_empty', 'chart_error', 'chart_show_all', 'chart_show_less', 'attention_overdue_one', 'attention_overdue_many', 'attention_returns_upcoming', 'attention_low_stock_one', 'attention_low_stock_many', 'chart_period', 'chart_checked_out', 'chart_view_category_deployable', 'chart_priced', 'chart_cost_timeline', 'chart_cost_monthly', 'chart_cost_quarterly', 'chart_cost_yearly', 'chart_cost_multi_year', 'chart_cost_quarter', 'chart_cost_undated', 'chart_cost_no_dates', 'chart_cost_period_detail', 'chart_cost_undated_label'])->mapWithKeys(fn ($key) => [$key => trans('presentation.'.$key)])->all()) }}">
    <p id="insights-message" role="status" aria-live="polite">{{ trans('general.loading') }}</p>
    <button type="button" id="insights-retry" class="btn btn-default" hidden>{{ trans('presentation.chart_retry') }}</button>
@else
<div>
@endif
    <div id="dashboard-tab-content">
        <div id="dashboard-overview" data-dashboard-view="dashboard-overview">
            <div class="row dashboard-row-eq dashboard-row-compact">
                <div class="col-md-12 dashboard-attention"><x-dashboard.insights section="summary" /></div>
                <div class="col-md-12"><x-dashboard.insights section="overview" /></div>
            </div>
        </div>

        @can('view', \App\Models\Asset::class)
            <div id="dashboard-distribution" data-dashboard-view="dashboard-distribution" class="dashboard-chart-section">
                <div class="row dashboard-row-eq dashboard-row-compact">
                    <div class="col-md-12"><x-dashboard.insights section="distribution" /></div>
                </div>
            </div>
            <div id="dashboard-purchases" data-dashboard-view="dashboard-purchases" class="dashboard-chart-section">
                <div class="row dashboard-row-eq dashboard-row-compact">
                    <div class="col-md-12"><x-dashboard.insights section="purchases" /></div>
                </div>
            </div>
        @endcan

        <div data-dashboard-view="dashboard-overview">
            <div class="row dashboard-row-eq dashboard-row-compact">
                <div class="col-md-12"><x-dashboard.recent-activity /></div>
            </div>
            @if (Gate::denies('view', \App\Models\Asset::class) && Gate::denies('view', \App\Models\User::class) && ! \App\Support\LowStock::canView() && ! \App\Support\CheckoutAcknowledgements::canView())
                <p class="help-block">{{ trans('presentation.reporting_unavailable') }}</p>
            @endif
        </div>
    </div>
</div>
