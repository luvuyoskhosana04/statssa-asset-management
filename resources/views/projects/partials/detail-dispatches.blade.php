<p class="help-block">{{ trans('projects.dispatch_scope') }}</p>
<div class="table-responsive">
    <table class="table table-striped table-hover project-table">
        <thead>
            <tr>
                <th scope="col">{{ trans('projects.equipment') }}</th>
                <th scope="col">{{ trans('projects.dispatch_route') }}</th>
                <th scope="col">{{ trans('general.status') }}</th>
                <th scope="col" class="text-right">{{ trans('general.quantity') }}</th>
                <th scope="col">{{ trans('projects.dispatch_submitted') }}</th>
                <th scope="col">{{ trans('projects.approval_request') }}</th>
                <th scope="col">{{ trans('general.action') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($dispatches as $dispatch)
                @php
                    $equipment = collect(json_decode($dispatch->items, true) ?? []);
                    $submitted = \Carbon\Carbon::parse($dispatch->created_at);
                @endphp
                <tr>
                    <th scope="row">
                        @foreach ($equipment as $item)
                            <div>{{ $item['name'] ?? trans('projects.not_recorded') }} @if (!empty($item['tag']))<small>{{ $item['tag'] }}</small>@endif</div>
                        @endforeach
                    </th>
                    <td>
                        <div>{{ trans('projects.sending_location') }} · {{ $sendingLocations->get($dispatch->source_location_id) ?? trans('projects.not_recorded') }}</div>
                        <div>{{ trans('projects.recorded_location') }} · {{ $dispatch->target_name }}</div>
                    </td>
                    <td>{{ $equipment->pluck('status')->filter()->unique()->join(', ') ?: trans('projects.not_recorded') }}</td>
                    <td class="text-right">{{ number_format($equipment->sum('quantity')) }}</td>
                    <td><time datetime="{{ $submitted->toIso8601String() }}" data-project-time>{{ $submitted->translatedFormat('d M Y H:i') }}</time></td>
                    <td>{{ trans('projects.not_recorded') }}</td>
                    <td><a href="{{ route('hardware.bulkcheckout.receipt', $dispatch->id) }}">{{ trans('projects.view_dispatch') }}</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="project-empty">{{ trans('projects.dispatch_empty') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
{{ $dispatches->links() }}
