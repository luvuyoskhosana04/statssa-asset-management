<div class="table-responsive checkin-assignment-table">
    <table class="table table-striped">
        <thead>
            <tr>
                <th scope="col">{{ trans('general.item') }}</th>
                <th scope="col">{{ trans('general.category') }}</th>
                <th scope="col">{{ trans('general.qty') }}</th>
                <th scope="col">{{ trans('general.checked_out_to') }}</th>
                <th scope="col">{{ trans('general.location') }}</th>
                <th scope="col">{{ trans('general.purchase_cost') }}</th>
                <th scope="col">{{ trans('presentation.checkin_expected') }}</th>
                <th scope="col">{{ trans('table.actions') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                @php
                    $accessory = $item === 'accessories';
                    $record = $accessory ? $row->accessory : $row->component;
                    $target = $accessory ? $row->assignedTo : $row->assets->first();
                    $location = $target instanceof \App\Models\Location ? $target : ($target?->location ?? $record->location);
                    $quantity = $accessory ? 1 : $row->assigned_qty;
                    $date = $row->expected_checkin ? \Illuminate\Support\Carbon::parse($row->expected_checkin) : null;
                    $days = $date ? (int) abs($date->copy()->startOfDay()->diffInDays($now->copy()->startOfDay())) : 0;
                @endphp
                <tr>
                    <th scope="row"><a href="{{ route($item.'.show', $record) }}">{{ $record->name }}</a></th>
                    <td>{{ $record->category?->name ?? '—' }}</td>
                    <td>{{ $quantity }}</td>
                    <td>{{ $target?->display_name ?? $target?->name ?? '—' }}</td>
                    <td>{{ $location?->name ?? '—' }}</td>
                    <td>{{ $record->default_purchase_cost === null ? '—' : $costLabel($record->default_purchase_cost * $quantity, $record->location?->currency ?: $snipeSettings->default_currency) }}</td>
                    <td>
                        @if ($date)
                            <time datetime="{{ $date->toIso8601String() }}">{{ $date->translatedFormat('d M Y H:i') }}</time>
                            @if ($period === 'overdue')
                                <small class="checkin-date-overdue">{{ trans_choice('presentation.checkin_days_overdue', $days, ['days' => $days]) }}</small>
                            @endif
                        @else
                            {{ trans('presentation.checkin_undated') }}
                        @endif
                    </td>
                    <td>
                        @if ($target)
                            @can('checkin', $record)
                                <a class="btn btn-default" href="{{ route($item.'.checkin.show', $row->id) }}">{{ trans('presentation.checkin_action') }}</a>
                            @endcan
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8">{{ trans('presentation.checkin_empty') }}</td></tr>
            @endforelse
        </tbody>
    </table>
    {{ $rows->links() }}
</div>
