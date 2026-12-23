<p class="help-block">{{ trans('projects.office_items_help') }}</p>
<div class="table-responsive">
    <table class="table table-striped table-hover project-table">
        <thead><tr>
            <th scope="col">{{ trans('projects.office') }}</th>
            <th scope="col">{{ trans('projects.assets') }}</th>
            <th scope="col">{{ trans('projects.assigned_rate') }}</th>
            <th scope="col">{{ trans('projects.analytics_stage_stock') }}</th>
            <th scope="col">{{ trans('projects.analytics_stage_receipt') }}</th>
            @if ($counts['accessories'] !== null)<th scope="col">{{ trans('projects.accessories') }}</th>@endif
            @can('view', \App\Models\Consumable::class)<th scope="col">{{ trans('general.consumables') }}</th>@endcan
            @can('view', \App\Models\Component::class)<th scope="col">{{ trans('general.components') }}</th>@endcan
            <th scope="col">{{ trans('projects.purchase_value') }}</th>
            <th scope="col">{{ trans('projects.assigned_share') }}</th>
            <th scope="col">{{ trans('projects.needs_attention') }}</th>
            <th scope="col">{{ trans('general.action') }}</th>
        </tr></thead>
        <tbody>
        @forelse ($locations as $officeId => $items)
            @php
                $office = $items->first()?->location ?? $allocationLocations->get($officeId);
                $officeAssets = $assetDetails->only($items->pluck('id')->all());
                $accessoryAmounts = $officeAccessoryValues->get($officeId, collect());
                $values = $officeAssets->whereNotNull('value')->groupBy('currency')->map->sum('value')
                    ->union($accessoryAmounts->map(fn () => 0))->map(fn ($cents, $currency) => $cents + $accessoryAmounts->get($currency, 0));
                $assigned = $officeAssets->where('stage', 'issued')->count();
                $reserved = $officeAssets->where('stage', 'stock')->count();
                $awaitingReceipt = $items->filter(fn ($asset) => strcasecmp($asset->status?->name ?? '', 'Awaiting Receipt') === 0)->count();
                $rate = $items->isEmpty() ? 0 : round($assigned / $items->count() * 100);
                $attention = $officeAssets->filter(fn ($asset) => $asset['overdue'] || $asset['stage'] === 'awaiting')->count();
            @endphp
            <tr>
                <th scope="row"><a href="{{ route('projects.show', [$project, 'tab' => 'assets', 'office' => $officeId]) }}">{{ $office?->name ?? trans('general.unassigned') }}</a></th>
                <td>{{ number_format($items->count()) }}</td>
                <td>{{ number_format($assigned) }}</td>
                <td>{{ number_format($reserved) }}</td>
                <td>{{ number_format($awaitingReceipt) }}</td>
                @if ($counts['accessories'] !== null)<td>{{ number_format($officeAccessories->get($officeId, collect())->sum('pivot.qty')) }}</td>@endif
                @can('view', \App\Models\Consumable::class)<td>{{ trans('projects.not_recorded') }}</td>@endcan
                @can('view', \App\Models\Component::class)<td>{{ trans('projects.not_recorded') }}</td>@endcan
                <td>@forelse ($values as $currency => $cents)<div>{{ Helper::currencyDisplayLabel($currency) }} {{ number_format($cents / 100, 2) }}</div>@empty{{ trans('projects.not_recorded') }}@endforelse</td>
                <td>
                    <div class="project-utilisation"><progress max="100" value="{{ $rate }}" aria-label="{{ trans('projects.assigned_rate') }}"></progress><span>{{ $rate }}%</span></div>
                </td>
                <td>{{ $attention ? number_format($attention) : trans('projects.no_attention') }}</td>
                <td>@if ($items->isNotEmpty())<a href="{{ route('projects.show', [$project, 'tab' => 'assets', 'office' => $officeId]) }}">{{ trans('projects.view_location') }}</a>@endif</td>
            </tr>
        @empty
            <tr><td colspan="{{ 9 + (int) ($counts['accessories'] !== null) + (int) Gate::allows('view', \App\Models\Consumable::class) + (int) Gate::allows('view', \App\Models\Component::class) }}" class="project-empty">{{ trans('projects.no_office_inventory') }}</td></tr>
        @endforelse
        </tbody>
        @if ($locations->isNotEmpty())
            <tfoot><tr>
                <th scope="row">{{ trans('projects.all_offices') }}</th>
                <td>{{ number_format($counts['assets']) }}</td>
                <td colspan="3"></td>
                @if ($counts['accessories'] !== null)<td>{{ number_format($counts['accessories']) }}</td>@endif
                @can('view', \App\Models\Consumable::class)<td>{{ trans('projects.not_recorded') }}</td>@endcan
                @can('view', \App\Models\Component::class)<td>{{ trans('projects.not_recorded') }}</td>@endcan
                <td>@forelse ($totalValues as $currency => $cents)<div>{{ Helper::currencyDisplayLabel($currency) }} {{ number_format($cents / 100, 2) }}</div>@empty{{ trans('projects.not_recorded') }}@endforelse</td>
                <td colspan="3"></td>
            </tr></tfoot>
        @endif
    </table>
</div>
