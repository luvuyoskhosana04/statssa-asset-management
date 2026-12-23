@extends('projects.layout')
@section('title'){{ $project->name }} @parent @stop
@section('content')
@php
    $officeScoped = $tab === 'assets' && isset($filters['office']);
    $summaryAssets = $officeScoped ? $project->assets->filter(fn ($asset) => ($asset->location?->id ?? 0) == $filters['office']) : $project->assets;
    $summaryDetails = $assetDetails->only($summaryAssets->modelKeys());
    $stageCounts = $summaryDetails->countBy('stage');
    $stages = collect(['issued', 'stock', 'awaiting', 'other'])->mapWithKeys(fn ($stage) => [$stage => $stageCounts->get($stage, 0)])->all();
    $awaitingReceipt = $summaryAssets->filter(fn ($asset) => strcasecmp($asset->status?->name ?? '', 'Awaiting Receipt') === 0)->count();
    $values = $summaryDetails->whereNotNull('value')->groupBy('currency')->map->sum('value');
    $officeAmounts = $officeScoped ? $officeAccessoryValues->get($filters['office'], collect()) : collect();
    $officeValues = $values->union($officeAmounts->map(fn () => 0))
        ->map(fn ($cents, $currency) => $cents + $officeAmounts->get($currency, 0));
    $visibleHolders = Gate::allows('view', \App\Models\User::class) ? $summaryAssets
        ->where('assigned_type', \App\Models\User::class)->filter(fn ($asset) => $asset->assignedTo)->groupBy('assigned_to') : null;
    $exceptionCounts = $summaryAssets->countBy(fn ($asset) => \App\Support\OperationalAssetStatuses::exceptionCategory($asset->status?->name) ?? 'other');
@endphp
<section class="box box-default">
    <div class="box-header with-border project-toolbar">
        <div><h2 class="box-title">{{ $project->code }}</h2> <span class="project-status project-status-{{ $project->status }}">{{ $project->present()->status() }}</span></div>
        <div class="project-actions">
            <a class="btn btn-default" href="{{ route('projects.index') }}">{{ trans('projects.all') }}</a>
            @can('update', $project)
                <a class="btn btn-default" href="{{ route('projects.show', [$project, 'tab' => 'assets']).'#project-reservation' }}">{{ trans('projects.scan_to_reserve') }}</a>
            @endcan
            @if (Gate::allows('checkout', \App\Models\Asset::class) || Gate::allows('checkout', \App\Models\Accessory::class))
                <a class="btn btn-default" href="{{ route('hardware.bulkcheckout.show') }}">{{ trans('general.bulk_checkout') }}</a>
            @endif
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
            <div><dt>{{ trans('projects.source_information') }}</dt><dd>{{ trans('projects.directory_source') }}</dd></div>
            <div><dt>{{ trans('projects.source_confirmation') }}</dt><dd>{{ trans('projects.not_recorded') }}</dd></div>
            <div><dt>{{ trans('projects.approval_status') }}</dt><dd>{{ trans('projects.not_recorded') }}</dd></div>
            <div><dt>{{ trans('projects.code') }}</dt><dd>{{ $project->code }}</dd></div>
            <div><dt>{{ trans('projects.office') }}</dt><dd>{{ $project->location?->name ?? trans('general.unassigned') }}</dd></div>
            <div><dt>{{ trans('general.company') }}</dt><dd>{{ $project->company?->name ?? trans('general.unassigned') }}</dd></div>
        </dl>
        @if ($project->notes)<p class="project-notes">{{ $project->notes }}</p>@endif
    </div>
</section>
@if ($officeScoped)
    <div class="project-office-heading">
        <h2>{{ trans('projects.office_inventory', ['office' => $summaryAssets->first()?->location?->name ?? $allocationLocations->get((int) $filters['office'])?->name ?? trans('general.unassigned')]) }}</h2>
        <div class="project-actions">
            <a href="{{ route('projects.show', [$project, 'tab' => 'locations']) }}">{{ trans('projects.all_offices') }}</a>
            <a class="btn btn-default" href="{{ route('projects.show', [$project, 'tab' => 'assets', 'export' => 1] + $filters) }}">{{ trans('general.export') }}</a>
        </div>
    </div>
    <dl class="project-overview project-office-totals project-portfolio-card">
        <div><dt>{{ trans('projects.assets') }}</dt><dd>{{ number_format($summaryAssets->count()) }}</dd></div>
        <div><dt>{{ trans('projects.issued') }}</dt><dd>{{ number_format($stages['issued']) }}</dd></div>
        <div><dt>{{ trans('projects.stock') }}</dt><dd>{{ number_format($stages['stock']) }}</dd></div>
        <div><dt>{{ trans('projects.analytics_transit') }}</dt><dd>{{ number_format($exceptionCounts->get('transit', 0)) }}</dd></div>
        <div><dt>{{ trans('projects.analytics_stage_receipt') }}</dt><dd>{{ number_format($awaitingReceipt) }}</dd></div>
        @if ($counts['accessories'] !== null)
            <div><dt>{{ trans('projects.accessories') }}</dt><dd>{{ number_format($officeAccessories->get($filters['office'], collect())->sum('pivot.qty')) }}</dd></div>
        @endif
        <div><dt>{{ trans('projects.analytics_total_value') }}</dt><dd>@forelse($officeValues as $currency => $cents)<div>{{ Helper::currencyDisplayLabel($currency) }} {{ number_format($cents / 100, 2) }}</div>@empty{{ trans('projects.not_recorded') }}@endforelse</dd></div>
    </dl>
@endif
<div class="project-portfolio-grid {{ $officeScoped ? 'project-portfolio-pair' : '' }}">
    @unless($officeScoped)
    <section class="project-portfolio-card">
        <h2>{{ trans('projects.stock_and_value') }}</h2>
        <dl class="project-metric-list">
            <div><dt>{{ trans('projects.analytics_total_value') }}</dt><dd>@forelse($totalValues as $currency => $cents)<div>{{ Helper::currencyDisplayLabel($currency) }} {{ number_format($cents / 100, 2) }}</div>@empty{{ trans('projects.not_recorded') }}@endforelse</dd></div>
            <div><dt>{{ trans('projects.asset_purchase_value') }}</dt><dd>@forelse($values as $currency => $cents)<span>{{ Helper::currencyDisplayLabel($currency) }} {{ number_format($cents / 100, 2) }}</span>@empty{{ trans('projects.not_recorded') }}@endforelse</dd></div>
            <div><dt>{{ trans('projects.assets') }}</dt><dd>{{ number_format($summaryAssets->count()) }}</dd></div>
            @if($counts['accessories'] !== null)
                <div><dt>{{ trans('projects.accessories') }}</dt><dd>{{ number_format($counts['accessories']) }}</dd></div>
                <div><dt>{{ trans('projects.accessory_purchase_value') }}</dt><dd>@forelse($accessoryValues as $currency => $cents)<div>{{ Helper::currencyDisplayLabel($currency) }} {{ number_format($cents / 100, 2) }}</div>@empty{{ trans('projects.not_recorded') }}@endforelse</dd></div>
            @endif
            @can('view', \App\Models\Consumable::class)<div><dt>{{ trans('general.consumables') }}</dt><dd>{{ trans('projects.not_recorded') }}</dd></div>@endcan
            @can('view', \App\Models\Component::class)<div><dt>{{ trans('general.components') }}</dt><dd>{{ trans('projects.not_recorded') }}</dd></div>@endcan
            @if($counts['people'] !== null)<div><dt>{{ trans('projects.people') }}</dt><dd>{{ number_format($counts['people']) }}</dd></div>@endif
            @if($visibleHolders !== null)<div><dt>{{ trans('projects.current_asset_holders') }}</dt><dd>{{ number_format($visibleHolders->count()) }}</dd></div>@endif
        </dl>
    </section>
    @endunless
    <section class="project-portfolio-card">
        <h2>{{ trans('projects.assets_by_status') }}</h2>
        @include('projects.partials.status-breakdown')
    </section>
    <section class="project-portfolio-card">
        @if($officeScoped && $visibleHolders !== null)
            <h2>{{ trans('projects.current_asset_holders') }}</h2>
            <dl class="project-metric-list">
                @forelse($visibleHolders as $holderAssets)
                    <div><dt>{{ $holderAssets->first()->assignedTo->display_name }}</dt><dd>{{ number_format($holderAssets->count()) }}</dd></div>
                @empty
                    <div><dt>{{ trans('general.unassigned') }}</dt><dd>0</dd></div>
                @endforelse
            </dl>
        @else
            <h2>{{ trans('projects.returns_exceptions') }}</h2>
            <dl class="project-metric-list">
                <div><dt>{{ trans('projects.overdue') }}</dt><dd>{{ number_format($summaryDetails->where('overdue', true)->count()) }}</dd></div>
                @foreach(['lost', 'damaged', 'transit'] as $exception)
                    <div><dt>{{ trans('projects.analytics_'.$exception) }}</dt><dd>{{ number_format($exceptionCounts->get($exception, 0)) }}</dd></div>
                @endforeach
            </dl>
        @endif
    </section>
</div>
<section class="box box-default">
    <div class="box-header"><h2 id="project-details-title" class="box-title">{{ trans('projects.details_heading') }}</h2></div>
    <nav class="project-tabs project-detail-tabs" aria-labelledby="project-details-title">
        @foreach ($tabs as $item)
            @if ($item === 'history' || ($canViewStock[$item] ?? false) || ($counts[$item] ?? null) !== null)
                <a href="{{ route('projects.show', [$project, 'tab' => $item]) }}" @if ($tab === $item) aria-current="page" @endif>
                    {{ trans($item === 'consumables' ? 'general.consumables' : 'projects.'.$item) }}
                    @isset($counts[$item])<span class="project-tab-count">{{ number_format($counts[$item]) }}</span>@endisset
                </a>
            @endif
        @endforeach
    </nav>
    <div class="box-body">
        @if ($tab === 'assets')
        @include('projects.partials.detail-asset-types')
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
            @if (isset($filters['stage']) || isset($filters['search']))<a class="btn btn-link" href="{{ route('projects.show', [$project, 'tab' => 'assets'] + \Illuminate\Support\Arr::only($filters, ['office'])) }}">{{ trans('projects.clear_filters') }}</a>@endif
        </form>
        @can('update', $project)
        <details id="project-reservation" class="project-disclosure"><summary>{{ trans('projects.scan_to_reserve') }}</summary><form method="post" action="{{ route('projects.reserve', $project) }}" class="project-reserve">@csrf<p class="help-block" id="reserve-help">{{ trans('projects.reserve_help') }}</p><label for="project-identifiers">{{ trans('projects.identifiers') }}</label><textarea rows="4" class="form-control" id="project-identifiers" name="identifiers" required maxlength="10000" aria-describedby="reserve-help">{{ old('identifiers') }}</textarea><button class="btn btn-primary" type="submit">{{ trans('projects.reserve') }}</button></form></details>
        @endcan
        <div class="table-responsive"><table class="table table-striped table-hover project-table"><thead><tr><th scope="col">{{ trans('general.asset_tag') }}</th><th scope="col">{{ trans('general.asset_model') }}</th><th scope="col">{{ trans('general.status') }}</th><th scope="col">{{ trans('general.assigned') }}</th><th scope="col">{{ trans('projects.office') }}</th><th scope="col">{{ trans('projects.purchase_value') }}</th><th scope="col">{{ trans('projects.return_by') }}</th><th scope="col">{{ trans('general.action') }}</th></tr></thead><tbody>
            @forelse ($assets as $asset)
                @php $detail = $assetDetails[$asset->id]; @endphp
                <tr>
                    <th scope="row"><a href="{{ route('hardware.show', $asset) }}">{{ $asset->asset_tag }}</a><small class="text-muted">{{ $asset->name }}</small><small class="text-muted">{{ trans('general.serial_number') }} · {{ $asset->serial ?: trans('projects.not_recorded') }}</small></th>
                    <td>{{ $asset->model?->name }}</td>
                    <td>{{ $asset->status?->name ?? trans('projects.not_recorded') }}<small class="text-muted">{{ trans('projects.analytics_stage_'.$detail['stage']) }}</small></td>
                    <td>@if ($asset->assigned_type === \App\Models\User::class && Gate::allows('view', \App\Models\User::class)){{ $asset->assigned?->display_name ?? trans('projects.not_recorded') }}@elseif ($asset->assigned_to){{ trans('projects.issued') }}@else{{ trans('general.unassigned') }}@endif</td>
                    <td>{{ $asset->location?->name ?? trans('general.unassigned') }}</td>
                    <td>{{ $detail['value'] === null ? trans('projects.not_recorded') : Helper::currencyDisplayLabel($detail['currency']).' '.number_format($detail['value'] / 100, 2) }}</td>
                    <td>@if ($asset->assigned_to || $asset->expected_checkin){{ $detail['due']?->translatedFormat('d M Y') }}@endif
                        @if ($detail['overdue'])<small class="project-attention">{{ trans('projects.overdue') }}</small>@endif
                    </td>
                    <td><div class="project-actions">
                        @if ($asset->assigned_to)
                            @can('checkin', $asset)<a class="btn btn-default btn-sm" href="{{ route('hardware.checkin.create', $asset) }}">{{ trans('general.checkin') }}</a>@endcan
                        @else
                            @can('update', $project)<form method="post" action="{{ route('projects.release', [$project, $asset]) }}">@csrf @method('DELETE')<button class="btn btn-default btn-sm" type="submit">{{ trans('projects.release') }}</button></form>@endcan
                        @endif
                    </div></td>
                </tr>
            @empty<tr><td colspan="8" class="project-empty">{{ trans($filters ? 'projects.filtered_assets_empty' : 'projects.no_assets') }}</td></tr>@endforelse
        </tbody></table></div>
        @elseif ($tab === 'dispatches')
        @include('projects.partials.detail-dispatches')
        @elseif (isset($canViewStock[$tab]))
        <p class="project-empty">{{ trans('projects.project_stock_untracked', ['type' => mb_strtolower(trans($tab === 'consumables' ? 'general.consumables' : 'projects.'.$tab))]) }}</p>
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
@push('js')<script src="{{ asset('js/projects.js') }}?v=14" nonce="{{ csrf_token() }}"></script>@endpush
