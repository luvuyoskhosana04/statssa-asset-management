@props(['chart', 'title'])
@php
    [$group, $linkLabel] = match ($chart) {
        'statuses' => ['status', 'chart_view_active'],
        'categories' => ['category', 'chart_view_active_category'],
        'locations' => ['location', 'chart_view_active_location'],
        'cost_location' => ['location', 'chart_view_priced_location'],
        'cost_manufacturer' => ['manufacturer', 'chart_view_priced_manufacturer'],
        'cost_department' => ['department', 'chart_view_priced_department'],
    };
    $priced = str_starts_with($chart, 'cost_');
@endphp
<section class="box box-default dashboard-comparison" data-insight-chart="{{ $chart }}">
    <div class="box-header with-border"><h2 class="box-title">{{ $title }}</h2></div>
    <div class="box-body">
        @if ($chart === 'locations')
            <div class="location-chart-controls">
                <div role="tablist" aria-label="{{ $title }}">
                    <button type="button" role="tab" id="location-count-tab" aria-selected="true" aria-controls="location-chart-panel">{{ trans('presentation.chart_location_count') }}</button>
                    <button type="button" role="tab" id="location-value-tab" aria-selected="false" aria-controls="location-chart-panel" tabindex="-1">{{ trans('presentation.chart_location_value') }}</button>
                </div>
                <label class="location-chart-currency" hidden>{{ trans('presentation.chart_currency') }} <select class="form-control"></select></label>
            </div>
            <dl class="location-chart-summary" hidden>
                <div><dt>{{ trans('presentation.chart_active_assets') }}</dt><dd data-location-total></dd></div>
                <div><dt>{{ trans('presentation.chart_location_total_value') }}</dt><dd data-location-value></dd></div>
                <div><dt>{{ trans('general.locations') }}</dt><dd data-location-count></dd></div>
            </dl>
            <div id="location-chart-panel" role="tabpanel" aria-labelledby="location-count-tab"
                data-value-label="{{ trans('presentation.chart_location_total_value') }}"
                data-unknown-province="{{ trans('presentation.chart_province_unspecified') }}"
                data-unknown-province-key="{{ \App\Support\DashboardLocationProvinces::UNSPECIFIED }}"
                data-province-assets="{{ trans('presentation.chart_location_province_assets') }}"
                data-empty-value="{{ trans('presentation.chart_no_recorded_value') }}">
        @endif
        <div class="insight-bars" role="region" aria-label="{{ $title }}" @if ($chart === 'locations') id="location-chart-breakdown" @endif></div>
        <button type="button" class="btn btn-default btn-sm insight-expand" @if ($chart === 'locations') aria-controls="location-chart-breakdown" @endif hidden>{{ trans('presentation.chart_show_all', ['count' => '']) }}</button>
        @if ($chart === 'locations')
            </div>
        @endif
    </div>
    <div class="box-footer text-center">
        <a class="insight-chart-action" href="{{ route('hardware.index', ['status_type' => 'Active', 'chart_group' => $group]) }}" data-chart-group="{{ $group }}" @if ($priced) hidden @endif>{{ trans('presentation.'.$linkLabel) }}</a>
        @if ($chart === 'locations')
            <a class="insight-location-value-action" href="{{ route('hardware.index', ['status_type' => 'Active', 'chart_group' => 'location']) }}" hidden>{{ trans('presentation.chart_view_priced_location') }}</a>
        @endif
    </div>
</section>
