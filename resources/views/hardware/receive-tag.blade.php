@extends('layouts/default')
@section('title'){{ trans('presentation.receive_title') }} @parent @stop
@push('css')<link rel="stylesheet" href="{{ asset('css/asset-intake.css') }}?v=34">@endpush
@section('content')
@php
    $activeFilters = array_filter($filters, fn ($value) => $value !== null && $value !== '');
    $historyQuery = ['q' => $search, 'per_page' => $batches->perPage()] + $activeFilters;
    $clearUrl = route('hardware.receive.index', ['per_page' => $batches->perPage()]);
    $appliedFilters = array_filter([
        trans('general.search') => $search,
        trans('receiving_screen.from') => $filters['from'] ?? null,
        trans('receiving_screen.to') => $filters['to'] ?? null,
        trans('general.location') => $filters['location'] ?? null,
    ], fn ($value) => $value !== null && $value !== '');
@endphp
<section class="box box-default receipt-history-panel" aria-labelledby="receipt-history-heading">
    <div class="box-header with-border receipt-history-toolbar">
        <div class="receipt-history-intro">
            <h2 class="box-title" id="receipt-history-heading">{{ trans('presentation.receive_audit') }}</h2>
            <p class="text-muted">{{ trans('receiving_screen.history_help') }}</p>
        </div>
        <div class="receipt-history-tools receipt-history-actions">
            <form action="{{ route('hardware.receive.index') }}" method="get" class="receipt-history-search" role="search">
                <input type="hidden" name="per_page" value="{{ $batches->perPage() }}">
                @foreach ($activeFilters as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <div class="btn-group" data-search-start-collapsed>
                    <label for="receipt-history-search" class="sr-only">{{ trans('receiving_screen.search_receipts') }}</label>
                    <input type="search" id="receipt-history-search" name="q" value="{{ $search }}" class="form-control" placeholder="{{ trans('receiving_screen.search_receipts') }}" maxlength="200" data-no-field-ui>
                    <button class="btn btn-default" type="submit" aria-label="{{ trans('receiving_screen.search_receipts') }}"><x-icon type="search" /></button>
                </div>
            </form>
            <button class="btn btn-default receipt-filter-toggle collapsed" type="button" data-toggle="collapse" data-target="#receipt-history-filters" aria-controls="receipt-history-filters" aria-expanded="false">
                {{ trans('receiving_screen.filters') }}
            </button>
            <details class="asset-table-tools table-control-group receipt-table-tools">
                <summary class="btn btn-default">{{ trans('presentation.table_tools') }}</summary>
                <div class="asset-tools-panel table-control-panel">
                    <a href="{{ $batches->url($batches->currentPage()) }}" class="btn btn-default"><x-icon type="refresh" /> {{ trans('intake.refresh') }}</a>
                </div>
            </details>
            @can('receive', \App\Models\Asset::class)
                <a href="{{ route('hardware.receive.create', ['layout' => 'scan']) }}" class="btn btn-primary receipt-history-primary">{{ trans('receiving_screen.receive_assets') }}</a>
            @endcan
        </div>
    </div>
    <div class="box-body">
        <div id="receipt-history-filters" class="collapse">
            <form action="{{ route('hardware.receive.index') }}" method="get" class="receipt-filter-form">
                <input type="hidden" name="q" value="{{ $search }}">
                <input type="hidden" name="per_page" value="{{ $batches->perPage() }}">
                <fieldset class="receipt-filter-dates">
                    <legend>{{ trans('receiving_screen.date_range') }}</legend>
                    <div class="receipt-filter-date-fields">
                        <div>
                            <label for="receipt-from">{{ trans('receiving_screen.from') }}</label>
                            <input type="date" id="receipt-from" name="from" class="form-control" value="{{ $filters['from'] ?? '' }}" data-no-field-ui>
                        </div>
                        <div>
                            <label for="receipt-to">{{ trans('receiving_screen.to') }}</label>
                            <input type="date" id="receipt-to" name="to" class="form-control" value="{{ $filters['to'] ?? '' }}" data-no-field-ui>
                        </div>
                    </div>
                </fieldset>
                <div class="receipt-history-location">
                    <label for="receipt-location">{{ trans('general.location') }}</label>
                    <select id="receipt-location" name="location" class="form-control" data-no-field-ui>
                        <option value="">{{ trans('receiving_screen.all_locations') }}</option>
                        @foreach ($locations as $location)
                            <option value="{{ $location }}" @selected(($filters['location'] ?? '') === $location)>{{ $location }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="btn btn-default">{{ trans('receiving_screen.apply') }}</button>
            </form>
        </div>
        @if ($appliedFilters)
            <div class="receipt-applied-filters" role="group" aria-label="{{ trans('receiving_screen.applied_filters') }}">
                <ul class="list-unstyled">
                    @foreach ($appliedFilters as $label => $value)
                        <li><strong>{{ $label }}</strong> {{ $value }}</li>
                    @endforeach
                </ul>
                <a class="btn btn-link" href="{{ $clearUrl }}">{{ trans('receiving_screen.clear_filters') }}</a>
            </div>
        @endif
        <div class="table-responsive" tabindex="0" role="region" aria-labelledby="receipt-history-heading">
            <table class="table table-striped table-hover receipt-history-table">
                <thead><tr>
                    <th scope="col">{{ trans('receiving_screen.receipt_reference') }}</th>
                    <th scope="col" aria-sort="descending">{{ trans('presentation.receive_datetime') }} <span aria-hidden="true">↓</span></th>
                    <th scope="col">{{ trans('receiving_screen.received_by') }}</th>
                    <th scope="col">{{ trans('general.assets') }}</th>
                    <th scope="col">{{ trans('general.location') }}</th>
                    <th scope="col">{{ trans('receiving_screen.action') }}</th>
                </tr></thead>
                <tbody>
                @forelse ($batches as $batch)
                    @php
                        $reference = 'RCV-'.str_pad((string) $batch->id, 6, '0', STR_PAD_LEFT);
                        $url = route('hardware.receive.show', ['batchId' => $batch->id]);
                        $time = \Carbon\Carbon::parse($batch->created_at);
                    @endphp
                    <tr id="receipt-batch-{{ $batch->id }}">
                        <th scope="row">
                            <a href="{{ $url }}">{{ $reference }}</a>
                            <small class="receipt-subtext">{{ $batch->status_name ?? trans('presentation.receive_not_recorded') }}</small>
                        </th>
                        <td><time class="receipt-local-time" datetime="{{ $time->toIso8601String() }}">{{ $batch->created_at }} {{ config('app.timezone') }}</time></td>
                        <td>{{ $batch->receiver_name }}</td>
                        <td><strong>{{ number_format($batch->item_count) }}</strong></td>
                        <td>{{ $batch->location_name ?? trans('presentation.receive_existing_locations') }}</td>
                        <td><a class="btn btn-default btn-sm" href="{{ $url }}">{{ trans('receiving_screen.view_receipt') }}<span class="sr-only"> {{ $reference }}</span></a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="receipt-history-empty">{{ trans('presentation.'.($search === '' && !$activeFilters ? 'receive_history_empty' : 'receive_search_empty')) }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="box-footer receipt-history-pagination">
        <div class="receipt-pagination-detail">
            <span>{{ $batches->isEmpty() ? trans('receiving_screen.no_receipts') : trans('receiving_screen.showing_receipts', ['first' => $batches->firstItem(), 'last' => $batches->lastItem(), 'total' => $batches->total()]) }}</span>
            <div class="btn-group dropup">
                <button type="button" class="btn btn-primary dropdown-toggle" data-toggle="dropdown" aria-expanded="false">
                    {{ $batches->perPage() }} <span class="caret" aria-hidden="true"></span>
                    <span class="sr-only">{{ trans('receiving_screen.rows_per_page') }}</span>
                </button>
                <ul class="dropdown-menu">
                    @foreach ($pageSizes as $pageSize)
                        <li @class(['active' => $pageSize === $batches->perPage()])>
                            <a href="{{ route('hardware.receive.index', array_replace($historyQuery, ['per_page' => $pageSize])) }}" @if ($pageSize === $batches->perPage()) aria-current="true" @endif>{{ $pageSize }}</a>
                        </li>
                    @endforeach
                </ul>
            </div>
            <span aria-hidden="true">{{ trans('receiving_screen.rows_per_page') }}</span>
        </div>
        {{ $batches->links() }}
    </div>
</section>
@stop
@section('moar_scripts')
    <script src="{{ asset('js/receipt-history.js') }}?v=4"></script>
@stop
