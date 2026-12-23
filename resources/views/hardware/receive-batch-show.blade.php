@extends('layouts/default')
@section('title')RCV-{{ str_pad((string) $batch->id, 6, '0', STR_PAD_LEFT) }} @parent @stop
@section('content')
<section class="box box-default receipt-detail-panel" aria-labelledby="receipt-detail-heading">
    <div class="box-header with-border receipt-history-toolbar">
        <h2 class="box-title" id="receipt-detail-heading">{{ trans('presentation.receive_batch_reference') }} RCV-{{ str_pad((string) $batch->id, 6, '0', STR_PAD_LEFT) }}</h2>
        <div class="receipt-page-actions">
            <a href="{{ route('hardware.receive.index') }}" class="btn btn-default">{{ trans('presentation.receive_audit') }}</a>
            @can('receive', \App\Models\Asset::class)
                <a href="{{ route('hardware.receive.create', ['layout' => 'scan']) }}" class="btn btn-primary"><x-icon type="plus" /> {{ trans('receiving_screen.receive_assets') }}</a>
            @endcan
        </div>
    </div>
    <div class="box-body">
        @php
            $orderDetails = json_decode($items->first()->delivery_details ?? '{}', true) ?: [];
        @endphp
        <dl class="receipt-metadata">
            <div><dt>{{ trans('presentation.receive_datetime') }}</dt><dd><time class="receipt-local-time" datetime="{{ \Carbon\Carbon::parse($batch->created_at)->toIso8601String() }}">{{ $batch->created_at }} {{ config('app.timezone') }}</time></dd></div>
            <div><dt>{{ trans('presentation.receive_receiver') }}</dt><dd>{{ $batch->receiver_name }}</dd></div>
            <div><dt>{{ trans('presentation.receive_items') }}</dt><dd>{{ $items->count() }}</dd></div>
            <div><dt>{{ trans('presentation.receive_saved_status') }}</dt><dd>{{ $batch->status_name ?? trans('presentation.receive_not_recorded') }}</dd></div>
            @foreach (['supplier', 'purchase_date', 'unit_price', 'expected'] as $field)
                @if (isset($orderDetails[$field]))
                    <div>
                        <dt>{{ trans('intake.'.($field === 'expected' ? 'expected_items' : $field)) }}</dt>
                        <dd>@if ($field === 'unit_price'){{ \App\Helpers\Helper::currencyDisplayLabel($orderDetails['currency'] ?? null) }} @endif{{ $orderDetails[$field] }}</dd>
                    </div>
                @endif
            @endforeach
        </dl>
    </div>
</section>
<section class="box box-default receipt-detail-panel" aria-labelledby="receipt-assets-heading">
    <div class="box-header with-border">
        <h2 class="box-title" id="receipt-assets-heading">{{ trans('general.assets') }}</h2>
        <p class="help-block" id="receipt-assets-help">{{ trans('presentation.receive_snapshot') }}</p>
    </div>
    <div class="box-body receipt-assets-body">
        @php
            $columns = [
                'asset' => trans('general.asset'),
                'previous_tag' => trans('presentation.receive_previous_tag'),
                'asset_tag' => trans('presentation.receive_new_tag'),
                'condition' => trans('presentation.receive_condition'),
                'delivery' => trans('intake.delivery_details'),
                'notes' => trans('general.notes'),
                'actions' => trans('button.actions'),
            ];
            $notRecorded = trans('presentation.receive_not_recorded');
            $deliveryFields = ['room_number', 'invoice_number', 'delivery_date', 'warranty_start', 'warranty_end', 'destination', 'custodian', 'personnel_number', 'department', 'responsible_employee_number'];
        @endphp
        <table class="table table-striped receipt-detail-table" role="table" aria-labelledby="receipt-assets-heading" aria-describedby="receipt-assets-help">
            <thead role="rowgroup">
                <tr role="row">
                    @foreach ($columns as $label)
                        <th scope="col" role="columnheader">{{ $label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody role="rowgroup">
        @foreach ($items as $item)
            @php
                $delivery = json_decode($item->delivery_details ?? '{}', true) ?: [];
            @endphp
            <tr role="row">
                <th scope="row" role="rowheader" class="receipt-asset-identity">
                    {{ $item->model_name ?? $notRecorded }}
                    <small class="receipt-subtext">{{ trans('general.serial_number') }}: {{ $item->serial ?: $notRecorded }}</small>
                    <small class="receipt-subtext">{{ trans('general.location') }}: {{ $item->location_name ?? $notRecorded }}</small>
                    <small class="receipt-subtext">{{ trans('receiving_screen.receipt_order_number') }}: {{ $item->order_number ?? $notRecorded }}</small>
                </th>
                <td role="cell"><span class="receipt-cell-label" aria-hidden="true">{{ $columns['previous_tag'] }}</span>{{ $item->previous_tag ?: $notRecorded }}</td>
                <td role="cell"><span class="receipt-cell-label" aria-hidden="true">{{ $columns['asset_tag'] }}</span><strong>{{ $item->asset_tag }}</strong></td>
                <td role="cell"><span class="receipt-cell-label" aria-hidden="true">{{ $columns['condition'] }}</span>{{ trans('presentation.receive_condition_'.$item->condition) }}</td>
                <td role="cell" class="receipt-asset-delivery">
                    <span class="receipt-cell-label" aria-hidden="true">{{ $columns['delivery'] }}</span>
                    @foreach ($deliveryFields as $field)
                        @if (!empty($delivery[$field]))
                            @php
                                $deliveryLabel = match ($field) {
                                    'department' => trans('intake.department').':',
                                    'responsible_employee_number' => trans('receiving_screen.receipt_responsive_official').':',
                                    'custodian' => trans('intake.delivery_custodian'),
                                    default => trans('intake.'.$field),
                                };
                            @endphp
                            <small class="receipt-subtext"><strong>{{ $deliveryLabel }}</strong>
                                {{ $field === 'destination' ? trans('intake.destination_'.$delivery[$field]) : $delivery[$field] }}
                            </small>
                        @endif
                    @endforeach
                    @if (!empty($delivery['confirmed']))
                        <small class="receipt-subtext">{{ trans('intake.delivery_signed') }}</small>
                    @endif
                    @if (!array_intersect_key($delivery, array_flip([...$deliveryFields, 'confirmed'])))
                        {{ $notRecorded }}
                    @endif
                </td>
                <td role="cell" class="receipt-asset-notes">
                    <span class="receipt-cell-label" aria-hidden="true">{{ $columns['notes'] }}</span>
                    <div class="receipt-saved-note">{{ $item->note ?: $notRecorded }}</div>
                </td>
                <td role="cell" class="receipt-asset-actions">
                    <span class="receipt-cell-label" aria-hidden="true">{{ $columns['actions'] }}</span>
                    @if (in_array($item->asset_id, $assetLinks))
                        <a href="{{ route('hardware.show', $item->asset_id) }}" class="btn btn-default btn-sm">{{ trans('presentation.receive_go_record') }}</a>
                    @else
                        <span class="text-muted">{{ trans('presentation.receive_record_unavailable') }}</span>
                    @endif
                </td>
            </tr>
        @endforeach
            </tbody>
        </table>
    </div>
</section>
@stop
@section('moar_scripts')<script src="{{ asset('js/receipt-history.js') }}?v=4"></script>@stop
