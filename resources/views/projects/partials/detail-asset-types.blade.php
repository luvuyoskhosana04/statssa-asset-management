<section class="project-portfolio-card">
    <h3>{{ trans('projects.asset_type_summary') }}</h3>
    <p class="help-block">{{ trans('projects.asset_type_scope') }}</p>
    <div class="table-responsive">
        <table class="table project-table">
            <thead><tr>
                <th scope="col">{{ trans('projects.asset_type') }}</th>
                <th scope="col" class="text-right">{{ trans('projects.asset_type_available') }}</th>
                <th scope="col" class="text-right">{{ trans('projects.reserved_for_project') }}</th>
                <th scope="col" class="text-right">{{ trans('projects.distributed') }}</th>
                <th scope="col" class="text-right">{{ trans('projects.not_yet_distributed') }}</th>
            </tr></thead>
            <tbody>
                @forelse ($summaryAssets->groupBy(fn ($asset) => $asset->model?->category?->name ?? trans('projects.not_recorded'))->sortKeys() as $type => $items)
                    @php
                        $details = $assetDetails->only($items->modelKeys());
                        $distributed = $items->filter(fn ($asset) => $details[$asset->id]['stage'] === 'issued' || \App\Support\OperationalAssetStatuses::exceptionCategory($asset->status?->name) === 'transit');
                        $available = $details->where('available', true)->count();
                    @endphp
                    <tr>
                        <th scope="row">{{ $type }}</th>
                        <td class="text-right">{{ number_format($available) }}</td>
                        <td class="text-right">{{ number_format($details->where('stage', 'stock')->count()) }}</td>
                        <td class="text-right">{{ number_format($distributed->count()) }}</td>
                        <td class="text-right">{{ number_format($items->count() - $distributed->count()) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="project-empty">{{ trans('projects.no_assets') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
