@extends('projects.layout')
@section('title'){{ $project->name }} @parent @stop
@section('content')
<section class="box box-default">
    <div class="box-header with-border project-toolbar">
        <div><h2 class="box-title">{{ $project->code }}</h2> <span class="project-status project-status-{{ $project->status }}">{{ $project->present()->status() }}</span></div>
        <div class="project-actions">
            <a class="btn btn-default" href="{{ route('projects.index') }}">{{ trans('projects.all') }}</a>
            @can('issue', $project)
                @if ($project->status === 'active' && $project->start_date->lte(today()) && $project->end_date->gte(today()))
                    <form method="post" action="{{ route('projects.issue.start') }}">
                        @csrf
                        <input type="hidden" name="project_id" value="{{ $project->id }}">
                        <button type="submit" class="btn btn-primary">{{ trans('projects.start_session') }}</button>
                    </form>
                @endif
            @endcan
        </div>
    </div>
    <div class="box-body">
        <dl class="project-overview">
            <div><dt>{{ trans('projects.start_date') }}</dt><dd>{{ $project->start_date->translatedFormat('d M Y') }}</dd></div>
            <div><dt>{{ trans('projects.end_date') }}</dt><dd>{{ $project->end_date->translatedFormat('d M Y') }}</dd></div>
            <div><dt>{{ trans('general.data_source') }}</dt><dd>{{ trans('projects.directory_source') }}</dd></div>
            <div><dt>{{ trans('projects.office') }}</dt><dd>{{ $project->location?->name ?? trans('general.unassigned') }}</dd></div>
            <div><dt>{{ trans('general.company') }}</dt><dd>{{ $project->company?->name ?? trans('general.unassigned') }}</dd></div>
        </dl>
        @if ($project->notes)<p class="project-notes">{{ $project->notes }}</p>@endif
    </div>
</section>
<div class="row insight-summary-row">
    @foreach (['assets' => $counts['assets'], 'stock' => $assetDetails->where('stage', 'stock')->count(), 'issued' => $assetDetails->where('stage', 'issued')->count(), 'overdue' => $assetDetails->where('overdue', true)->count()] as $label => $value)
    <div class="col-sm-3"><section class="box box-default insight-summary"><div class="box-header with-border"><h2 class="box-title">{{ trans('projects.'.$label) }}</h2></div><div class="box-body"><strong class="insight-metric">{{ number_format($value) }}</strong></div></section></div>
    @endforeach
</div>
<section class="box box-default">
    <div class="box-header"><h2 id="project-details-title" class="box-title">{{ trans('projects.details_heading') }}</h2></div>
    <nav class="project-tabs project-detail-tabs" aria-labelledby="project-details-title">
        @foreach (['locations', 'people', 'assets', 'accessories', 'history'] as $item)
            @if ($item === 'history' || $counts[$item] !== null)
                <a href="{{ route('projects.show', [$project, 'tab' => $item]) }}" @if ($tab === $item) aria-current="page" @endif>
                    {{ trans('projects.'.$item) }}
                    @if ($item !== 'history')<span class="project-tab-count">{{ number_format($counts[$item]) }}</span>@endif
                </a>
            @endif
        @endforeach
    </nav>
    <div class="box-body">
        @if ($tab === 'assets')
        <form class="project-filters" method="get" action="{{ route('projects.show', $project) }}">
            <input type="hidden" name="tab" value="assets">
            @if (isset($filters['office']))<input type="hidden" name="office" value="{{ $filters['office'] }}">@endif
            <div><label for="project-asset-stage">{{ trans('projects.stage') }}</label>
                <select class="form-control" id="project-asset-stage" name="stage" data-no-field-ui>
                    <option value="">{{ trans('projects.all_projects_filter') }}</option>
                    @foreach (['stock', 'awaiting', 'issued', 'other', 'attention'] as $stage)
                        <option value="{{ $stage }}" @selected(($filters['stage'] ?? null) === $stage)>{{ trans($stage === 'attention' ? 'projects.needs_attention' : 'projects.analytics_stage_'.$stage) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="project-search"><label for="project-asset-search">{{ trans('general.search') }}</label><input type="search" class="form-control" id="project-asset-search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="{{ trans('projects.asset_search') }}" data-no-field-ui></div>
            <button class="btn btn-default">{{ trans('projects.analytics_apply') }}</button>
            @if ($filters)<a class="btn btn-link" href="{{ route('projects.show', [$project, 'tab' => 'assets']) }}">{{ trans('projects.clear_filters') }}</a>@endif
        </form>
        @can('update', $project)
        <details class="project-disclosure"><summary>{{ trans('projects.reserve') }}</summary><form method="post" action="{{ route('projects.reserve', $project) }}" class="project-reserve">@csrf<p class="help-block" id="reserve-help">{{ trans('projects.reserve_help') }}</p><label for="project-identifiers">{{ trans('projects.identifiers') }}</label><textarea rows="4" class="form-control" id="project-identifiers" name="identifiers" required maxlength="10000" aria-describedby="reserve-help">{{ old('identifiers') }}</textarea><button class="btn btn-primary" type="submit">{{ trans('projects.reserve') }}</button></form></details>
        @endcan
        <div class="table-responsive"><table class="table table-striped table-hover project-table"><thead><tr><th scope="col">{{ trans('general.asset_tag') }}</th><th scope="col">{{ trans('general.asset_model') }}</th><th scope="col">{{ trans('general.status') }}</th><th scope="col">{{ trans('general.assigned') }}</th><th scope="col">{{ trans('projects.office') }}</th><th scope="col">{{ trans('projects.purchase_value') }}</th><th scope="col">{{ trans('projects.return_by') }}</th><th scope="col">{{ trans('general.action') }}</th></tr></thead><tbody>
            @forelse ($assets as $asset)
                @php $detail = $assetDetails[$asset->id]; @endphp
                <tr>
                    <th scope="row"><a href="{{ route('hardware.show', $asset) }}">{{ $asset->asset_tag }}</a><small class="text-muted">{{ $asset->name }}</small></th>
                    <td>{{ $asset->model?->name }}</td>
                    <td>{{ $asset->status?->name ?? trans('projects.not_recorded') }}<small class="text-muted">{{ trans('projects.analytics_stage_'.$detail['stage']) }}</small></td>
                    <td>@if ($asset->assigned_type === \App\Models\User::class && Gate::allows('view', \App\Models\User::class)){{ $asset->assigned?->display_name ?? trans('projects.not_recorded') }}@elseif ($asset->assigned_to){{ trans('projects.issued') }}@else{{ trans('general.unassigned') }}@endif</td>
                    <td>{{ $asset->location?->name ?? trans('general.unassigned') }}</td>
                    <td>{{ $detail['value'] === null ? trans('projects.not_recorded') : Helper::currencyDisplayLabel($detail['currency']).' '.number_format($detail['value'] / 100, 2) }}</td>
                    <td>@if ($asset->assigned_to || $asset->expected_checkin){{ $detail['due']?->translatedFormat('d M Y') }}@endif
                        @if ($detail['overdue'])<small class="project-attention">{{ trans('projects.overdue') }}</small>@endif
                    </td>
                    <td><div class="project-actions">@if ($asset->assigned_to)@can('checkin', $asset)<a class="btn btn-default btn-sm" href="{{ route('hardware.checkin.create', $asset) }}">{{ trans('general.checkin') }}</a>@endcan @else @can('update', $project)<form method="post" action="{{ route('projects.release', [$project, $asset]) }}">@csrf @method('DELETE')<button class="btn btn-default btn-sm" type="submit">{{ trans('projects.release') }}</button></form>@endcan @endif</div></td>
                </tr>
            @empty<tr><td colspan="8" class="project-empty">{{ trans($filters ? 'projects.filtered_assets_empty' : 'projects.no_assets') }}</td></tr>@endforelse
        </tbody></table></div>
        @elseif ($tab === 'accessories')
        @include('projects.partials.detail-accessories')
        @elseif ($tab === 'people')
        @include('projects.partials.detail-employees')
        @elseif ($tab === 'locations')
        @include('projects.partials.detail-locations')
        @else
        <div class="table-responsive"><table class="table table-striped project-table"><thead><tr><th scope="col">{{ trans('general.date') }}</th><th scope="col">{{ trans('general.action') }}</th><th scope="col">{{ trans('general.details') }}</th></tr></thead><tbody>@forelse ($events as $event)<tr><td><time datetime="{{ \Carbon\Carbon::parse($event->created_at)->toIso8601String() }}" data-project-time>{{ $event->created_at }}</time></td><th scope="row">{{ trans('projects.action_'.$event->action) }}</th><td>{{ $event->description }}</td></tr>@empty<tr><td colspan="3" class="project-empty">{{ trans('projects.no_history') }}</td></tr>@endforelse</tbody></table></div>{{ $events->appends(['tab' => 'history'])->links() }}
        @endif
    </div>
</section>
@stop
@push('js')<script src="{{ asset('js/projects.js') }}?v=1" nonce="{{ csrf_token() }}"></script>@endpush
