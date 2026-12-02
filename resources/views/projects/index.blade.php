@extends('projects.layout')
@section('title'){{ trans('projects.title') }} @parent @stop
@section('content')
<section class="box box-default">
    <div class="box-header with-border project-toolbar project-list-header">
        <nav class="project-tabs project-index-tabs" aria-label="{{ trans('projects.title') }}">
            <a href="{{ route('projects.index') }}" @if($tab === 'projects') aria-current="page" @endif>{{ trans('projects.all') }}</a>
            <a href="{{ route('projects.index', ['tab' => 'analytics']) }}" @if($tab === 'analytics') aria-current="page" @endif>{{ trans('projects.analytics_tab') }}</a>
        </nav>
        <div class="project-actions project-header-controls">
            @can('issue', \App\Models\Project::class)<a class="btn btn-primary" href="{{ route('projects.issue.index') }}">{{ trans('projects.issue') }}</a>@endcan
        </div>
    </div>
    <div class="box-body">
        @if($tab === 'analytics')
            @include('projects.partials.analytics')
        @else
        <div class="project-list-controls">
            <div><h2 class="project-section-title">{{ trans('projects.all') }}</h2>
                <p class="text-muted">{{ trans_choice('projects.directory_count', $projectCount, ['count' => number_format($projectCount)]) }}</p>
                <p class="help-block">{{ trans('projects.directory_value_basis') }}</p>
            </div>
            <form class="project-filters" method="get" action="{{ route('projects.index') }}">
                <div>
                    <label for="project-list-status">{{ trans('general.status') }}</label>
                    <select class="form-control" id="project-list-status" name="project_status" data-no-field-ui>
                        <option value="">{{ trans('projects.all') }}</option>
                        @foreach ($statuses as $status)<option value="{{ $status }}" @selected(($filters['project_status'] ?? null) === $status)>{{ trans('projects.'.$status) }}</option>@endforeach
                    </select>
                </div>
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
        <table id="projectsListingTable" data-cookie-id-table="projectsListingTable" class="table table-striped snipe-table project-table"
               data-url="{{ route('projects.index', ['table' => 1] + $filters) }}" data-side-pagination="server"
               data-start-label="{{ trans('projects.start_date') }}" data-end-label="{{ trans('projects.end_date') }}"
               data-empty-value="{{ trans('projects.not_recorded') }}" data-no-assets="{{ trans('projects.directory_no_assets') }}" data-status-label="{{ trans('projects.assets_by_status') }}"
               data-not-tracked="{{ trans('projects.allocation_not_tracked') }}" data-no-attention="{{ trans('projects.no_attention') }}"
               data-pagination="true" data-search="true" data-show-refresh="true" data-sort-name="name" data-sort-order="asc">
            <thead><tr>
                <th data-field="name" data-sortable="true" data-formatter="projectNameFormatter">{{ trans('projects.result_project') }}</th>
                <th data-field="start_date" data-sortable="true" data-visible="false">{{ trans('projects.start_date') }}</th>
                <th data-field="end_date" data-sortable="true" data-formatter="projectDatesFormatter">{{ trans('projects.dates') }}</th>
                <th data-field="status" data-sortable="true" data-formatter="projectStatusFormatter">{{ trans('general.status') }}</th>
                <th data-field="assets_count" data-align="center" class="project-directory-number" data-sortable="true">{{ trans('projects.assets') }}</th>
                @can('view', \App\Models\Accessory::class)<th data-field="accessories_count" data-align="center" class="project-directory-number" data-sortable="true">{{ trans('general.accessories') }}</th>@endcan
                @can('view', \App\Models\Consumable::class)<th data-field="consumables_count" data-align="center" class="project-directory-number" data-formatter="projectUntrackedFormatter">{{ trans('general.consumables') }}</th>@endcan
                @can('view', \App\Models\Component::class)<th data-field="components_count" data-align="center" class="project-directory-number" data-formatter="projectUntrackedFormatter">{{ trans('general.components') }}</th>@endcan
                <th data-field="purchase_values" data-align="right" data-formatter="projectValueFormatter">{{ trans('projects.total_value') }}</th>
                <th data-field="assets_by_status" data-formatter="projectAssetStatusFormatter">{{ trans('projects.assets_by_status') }}</th>
                <th data-field="offices_count" data-align="center" class="project-directory-number" data-sortable="true">{{ trans('projects.offices') }}</th>
                <th data-field="attention_count" data-align="center" class="project-directory-attention" data-sortable="true" data-formatter="projectAttentionFormatter">{{ trans('projects.needs_attention') }}</th>
            </tr></thead>
        </table>
        @endif
    </div>
</section>
@stop
@section('moar_scripts')
<script src="{{ asset('js/projects.js') }}?v=13" nonce="{{ csrf_token() }}"></script>
@if($tab === 'projects')
@include('partials.bootstrap-table', ['exportFile' => 'projects-export', 'search' => true])
@endif
@stop
