@extends('layouts/edit-form', [
    'requiredOnly' => true,
    'createText' => trans('admin/kits/general.create'),
    'updateText' => trans('admin/kits/general.update'),
    'helpTitle' => trans('admin/kits/general.about_kits_title'),
    'helpText' => trans('admin/kits/general.about_kits_text'),
    'container_classes' => 'col-lg-10 col-lg-offset-1 col-md-12',
    'formAction' => route('kits.update', $item),
])

@section('inputFields')
    <div class="kit-definition-help">
        <p class="kit-eyebrow">{{ trans('admin/kits/general.template_label') }}</p>
        <p>{{ trans('admin/kits/general.template_help') }}</p>
    </div>
    @include('partials.forms.edit.name', ['translated_name' => trans('general.name')])
@stop

@section('content')
    @parent
    @php
        $kitSections = [
            'models' => ['kit-model', 'asset_models', 'add_model', \App\Presenters\PredefinedKitPresenter::dataTableModels()],
            'licenses' => ['kit-license', 'licenses', 'append_license', \App\Presenters\PredefinedKitPresenter::dataTableLicenses()],
            'consumables' => ['kit-consumable', 'consumables', 'append_consumable', \App\Presenters\PredefinedKitPresenter::dataTableConsumables()],
            'accessories' => ['kit-accessory', 'accessories', 'append_accessory', \App\Presenters\PredefinedKitPresenter::dataTableAccessories()],
        ];
    @endphp

    <x-container class="col-lg-10 col-lg-offset-1 col-md-12">
        <div class="kit-definition-layout">
            <div class="kit-definition-list">
                @foreach ($kitSections as $type => [$modal, $label, $action, $columns])
                    @php($tableId = 'kit'.ucfirst($type).'Table')
                    <section class="box box-default record-list" aria-labelledby="{{ $tableId }}-title">
                        <div class="box-header with-border kit-category-header">
                            <h2 class="box-title" id="{{ $tableId }}-title">{{ trans('general.'.$label) }}</h2>
                            <a href="{{ route('modal.show', ['type' => $modal, 'itemId' => $item->id]) }}"
                                data-refresh="{{ $tableId }}" data-toggle="modal" data-target="#createModal"
                                class="btn btn-primary">
                                <i class="fas fa-plus" aria-hidden="true"></i>
                                {{ trans('admin/kits/general.'.$action) }}
                            </a>
                        </div>
                        <div class="box-body">
                            @if ($type === 'models')
                                <p class="kit-model-help">{{ trans('admin/kits/general.model_help') }}</p>
                            @endif
                            <table
                                id="{{ $tableId }}"
                                aria-labelledby="{{ $tableId }}-title"
                                class="table table-striped snipe-table"
                                data-cookie-id-table="{{ $tableId }}"
                                data-columns="{{ $columns }}"
                                data-side-pagination="client"
                                data-sort-order="asc"
                                data-sort-name="name"
                                data-url="{{ route('api.kits.'.$type.'.index', $item->id) }}"
                                data-export-options='{
                                    "fileName": "export-kit-{{ $type }}-{{ date('Y-m-d') }}",
                                    "ignoreColumn": ["actions","image","change","checkbox","checkincheckout","icon"]
                                }'>
                            </table>
                        </div>
                    </section>
                @endforeach
            </div>

            <div class="box box-default kit-definition-summary">
                <div class="box-body" id="kit-stock-snapshot"
                    data-stock-url="{{ route('kits.edit', ['kit' => $item, 'snapshot' => 'stock']) }}"
                    aria-live="polite">
                    @fragment('kit-stock-snapshot')
                        <x-kit-summary :kit="$item" />
                    @endfragment
                </div>
            </div>
        </div>
    </x-container>
@stop

@section('moar_scripts')
    @include('partials.bootstrap-table')
    <script nonce="{{ csrf_token() }}">
        const kitStockSnapshot = document.getElementById('kit-stock-snapshot');
        let pendingStockSnapshot;

        $('.kit-definition-list .snipe-table').on('refresh.bs.table', () => {
            pendingStockSnapshot?.abort();
            pendingStockSnapshot = $.get(kitStockSnapshot.dataset.stockUrl).done((snapshot, status, response) => {
                if (response.getResponseHeader('X-Kit-Snapshot') === 'stock') {
                    kitStockSnapshot.innerHTML = snapshot;
                }
            });
        });
    </script>
@stop
