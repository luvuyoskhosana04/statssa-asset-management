<div class="table-responsive">
    <table class="table table-striped table-hover project-table">
        <thead><tr>
            <th scope="col">{{ trans('general.name') }}</th>
            <th scope="col">{{ trans('general.category') }}</th>
            <th scope="col">{{ trans('projects.allocation_quantity') }}</th>
            <th scope="col">{{ trans('projects.allocation_site') }}</th>
            <th scope="col">{{ trans('projects.unit_purchase_cost') }}</th>
            <th scope="col">{{ trans('projects.allocation_cost') }}</th>
            <th scope="col">{{ trans('projects.allocation_reference') }}</th>
        </tr></thead>
        <tbody>
        @forelse ($accessories as $accessory)
            @php
                $allocationLocation = $allocationLocations->get($accessory->pivot->from_location_id);
                $purchase = $accessory->orderItems->first();
                $currency = $purchase?->order?->currency ?: ($accessory->location?->currency ?: $defaultCurrency);
                $cost = $purchase?->price;
            @endphp
            <tr>
                <th scope="row"><a href="{{ route('accessories.show', $accessory) }}">{{ $accessory->name }}</a></th>
                <td>{{ $accessory->category?->name ?? trans('projects.not_recorded') }}</td>
                <td>{{ number_format($accessory->pivot->qty) }}</td>
                <td>{{ $allocationLocation?->name ?? trans('projects.not_recorded') }}</td>
                <td>{{ $cost === null ? trans('projects.not_recorded') : Helper::currencyDisplayLabel($currency).' '.number_format($cost, 2) }}</td>
                <td>{{ $cost === null ? trans('projects.not_recorded') : Helper::currencyDisplayLabel($currency).' '.number_format($cost * $accessory->pivot->qty, 2) }}</td>
                <td>{{ $accessory->pivot->reference ?: trans('projects.not_recorded') }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="project-empty">{{ trans('projects.no_accessories') }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
