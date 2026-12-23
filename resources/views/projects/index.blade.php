@extends('projects.layout')
@section('title'){{ trans('projects.title') }} @parent @stop
@section('content')
<section class="box box-default">
    <div class="box-header with-border project-toolbar project-list-header">
        <nav class="project-tabs project-index-tabs" aria-label="{{ trans('projects.title') }}">
            <a href="{{ route('projects.index', \Illuminate\Support\Arr::only($filters, ['project_status', 'office'])) }}" @if($tab === 'projects') aria-current="page" @endif>{{ trans('projects.all') }}</a>
            <a href="{{ route('projects.index', ['tab' => 'analytics'] + \Illuminate\Support\Arr::only($filters, ['project_status', 'office'])) }}" @if($tab === 'analytics') aria-current="page" @endif>{{ trans('projects.analytics_tab') }}</a>
        </nav>
        <div class="project-actions project-header-controls">
            @can('issue', \App\Models\Project::class)<a class="btn btn-primary" href="{{ route('projects.issue.index') }}">{{ trans('projects.issue') }}</a>@endcan
        </div>
    </div>
    <div class="box-body">
        @if($tab === 'analytics')
            <form class="project-filters project-portfolio-filters" method="get" action="{{ route('projects.index') }}">
                <input type="hidden" name="tab" value="analytics">
                @include('projects.partials.portfolio-filters')
                @if(count($analytics['currencies']) > 1)
                    <div><label for="project-value-currency">{{ trans('presentation.chart_currency') }}</label>
                        <select class="form-control" name="currency" id="project-value-currency" data-no-field-ui>
                            @foreach ($analytics['currencies'] as $currency)<option @selected($currency === $analytics['currency'])>{{ $currency }}</option>@endforeach
                        </select>
                    </div>
                @endif
                <button class="btn btn-primary" type="submit">{{ trans('projects.analytics_apply') }}</button>
                <button class="btn btn-default" name="export" value="1" type="submit">{{ trans('general.export') }}</button>
                <a href="{{ route('projects.index', ['tab' => 'analytics', 'sample' => 1]) }}">{{ trans('dashboard_reference.attention_show_sample') }}</a>
            </form>
            @include('projects.partials.analytics')
        @else
        <div class="project-portfolio-grid project-directory-summary">
            <section class="project-portfolio-card">
                <h3>{{ trans('projects.portfolio_summary') }}</h3>
                <dl class="project-metric-list">
                    <div><dt>{{ trans('projects.title') }}</dt><dd>{{ number_format($analytics['projects']) }}</dd></div>
                    <div><dt>{{ trans('projects.assets') }}</dt><dd>{{ number_format($analytics['assets']) }}</dd></div>
                    <div><dt>{{ trans('projects.analytics_total_value') }}</dt><dd>{{ Helper::currencyDisplayLabel($analytics['currency']) }} {{ number_format($analytics['value'] / 100, 2) }}</dd></div>
                    @if($analytics['accessories'] !== null)<div><dt>{{ trans('projects.accessories') }}</dt><dd>{{ number_format($analytics['accessories']) }}</dd></div>@endif
                    <div><dt>{{ trans('projects.stock_in_use') }}</dt><dd>{{ $analytics['assets'] ? round($analytics['stages']['issued'] / $analytics['assets'] * 100) : 0 }}%</dd></div>
                    <div><dt>{{ trans('projects.analytics_risk') }}</dt><dd>{{ Helper::currencyDisplayLabel($analytics['currency']) }} {{ number_format($analytics['at_risk'] / 100, 2) }}</dd></div>
                </dl>
            </section>
            <section class="project-portfolio-card">
                <h3>{{ trans('projects.assets_by_status') }}</h3>
                @include('projects.partials.status-breakdown', ['stages' => $analytics['stages']])
            </section>
            <section class="project-portfolio-card">
                <h3>{{ trans('projects.purchase_by_project') }}</h3>
                @include('projects.partials.portfolio-bars', ['chartRows' => array_slice($analytics['rows'], 0, 3), 'currency' => $analytics['currency'], 'metric' => 'value'])
                <a href="{{ route('projects.index', ['tab' => 'analytics'] + \Illuminate\Support\Arr::only($filters, ['project_status', 'office'])) }}">{{ trans('projects.analytics_tab') }}</a>
            </section>
        </div>
        <div class="project-list-controls">
            <div class="project-list-intro"><h2 class="project-section-title" id="project-list-title">{{ trans('projects.all') }}</h2>
                <p class="text-muted">{{ trans_choice('projects.directory_count', $projectCount, ['count' => number_format($projectCount)]) }}</p>
                <p class="help-block">{{ trans('projects.directory_value_basis') }}</p>
                <p class="help-block">{{ trans('projects.directory_source_help') }} {{ trans('projects.directory_scope_help') }}</p>
                <a href="{{ route('projects.index', ['sample' => 1]) }}">{{ trans('dashboard_reference.attention_show_sample') }}</a>
            </div>
            <form class="project-filters" method="get" action="{{ route('projects.index') }}">
                @include('projects.partials.portfolio-filters')
                <div>
                    <label for="project-list-show">{{ trans('projects.show_filter') }}</label>
                    <select class="form-control" id="project-list-show" name="show" data-no-field-ui>
                        <option value="">{{ trans('projects.all_projects_filter') }}</option>
                        <option value="ending" @selected(($filters['show'] ?? null) === 'ending')>{{ trans('projects.ending_soon') }}</option>
                        <option value="attention" @selected(($filters['show'] ?? null) === 'attention')>{{ trans('projects.needs_attention') }}</option>
                    </select>
                </div>
                <button class="btn btn-default" type="submit">{{ trans('projects.analytics_apply') }}</button>
            </form>
        </div>
        <table id="projectsListingTable" data-cookie-id-table="projectsListingTable" class="table table-striped table-hover snipe-table project-table" aria-labelledby="project-list-title"
               data-url="{{ route('projects.index', ['table' => 1] + $filters) }}" data-side-pagination="server"
               data-start-label="{{ trans('projects.start_date') }}" data-end-label="{{ trans('projects.end_date') }}"
               data-empty-value="{{ trans('projects.not_recorded') }}" data-no-assets="{{ trans('projects.directory_no_assets') }}" data-available-label="{{ trans('projects.available_assets') }}"
               data-not-tracked="{{ trans('projects.allocation_not_tracked') }}" data-no-attention="{{ trans('projects.no_attention') }}"
               data-pagination="true" data-search="true" data-show-refresh="true" data-sort-name="name" data-sort-order="asc">
            <thead><tr>
                <th data-field="name" data-align="left" data-sortable="true" data-formatter="projectNameFormatter">{{ trans('projects.result_project') }}</th>
                <th data-field="start_date" data-align="left" data-sortable="true" data-visible="false">{{ trans('projects.start_date') }}</th>
                <th data-field="end_date" data-align="left" data-sortable="true" data-formatter="projectDatesFormatter">{{ trans('projects.dates') }}</th>
                <th data-field="status" data-sortable="true" data-formatter="projectStatusFormatter">{{ trans('general.status') }}</th>
                <th data-field="assets_count" data-align="right" class="project-directory-number" data-sortable="true">{{ trans('projects.assets') }}</th>
                @can('view', \App\Models\Accessory::class)<th data-field="accessories_count" data-align="right" class="project-directory-number" data-sortable="true" data-formatter="projectAccessoriesFormatter">{{ trans('general.accessories') }}</th>@endcan
                @can('view', \App\Models\Consumable::class)<th data-field="consumables_count" data-align="right" class="project-directory-number" data-formatter="projectUntrackedFormatter">{{ trans('general.consumables') }}</th>@endcan
                @can('view', \App\Models\Component::class)<th data-field="components_count" data-align="right" class="project-directory-number" data-formatter="projectUntrackedFormatter">{{ trans('general.components') }}</th>@endcan
                <th data-field="purchase_values" data-align="right" class="project-directory-number" data-formatter="projectValueFormatter">{{ trans('projects.total_value') }}</th>
                <th data-field="available_assets_count" data-formatter="projectAvailabilityFormatter">{{ trans('projects.available_assets') }}</th>
                <th data-field="offices_count" data-align="right" class="project-directory-number" data-sortable="true">{{ trans('projects.offices') }}</th>
                <th data-field="attention_count" data-align="right" class="project-directory-attention" data-sortable="true" data-formatter="projectAttentionFormatter">{{ trans('projects.needs_attention') }}</th>
            </tr></thead>
        </table>
        @endif
    </div>
</section>
@stop
@section('moar_scripts')
<script src="{{ asset('js/projects.js') }}?v=17" nonce="{{ csrf_token() }}"></script>
@if($tab === 'projects')
@include('partials.bootstrap-table', ['exportFile' => 'projects-export', 'search' => true])
@endif
@stop
