@extends('layouts/default')
@section('title'){{ trans('presentation.receive_title') }}@stop
@push('css')<link rel="stylesheet" href="{{ asset('css/asset-intake.css') }}?v=26">@endpush
@section('header_right')
    @can('receive', \App\Models\Asset::class)
        <a href="{{ route('hardware.receive.create', ['sample' => 1]) }}" class="btn btn-primary"><x-icon type="plus" /> {{ trans('receiving_screen.receive_assets') }}</a>
    @endcan
@stop
@section('content')
@php
    $query = ['sample' => 1] + array_filter(['q' => $search] + $filters, fn ($value) => $value !== null && $value !== '');
    $batches->appends($query);
@endphp
<div class="receiving-screen">
    <div class="receiving-intro">
        <p>{{ trans('receiving_screen.history_intro') }} <span class="receiving-sample">{{ trans('receiving_screen.sample') }}</span></p>
        <a href="{{ route('hardware.receive.index') }}">{{ trans('receiving_screen.show_current') }}</a>
    </div>
    <section class="box box-default receiving-card" aria-labelledby="receipt-history-heading">
        <div class="box-header">
            <h2 class="box-title" id="receipt-history-heading">{{ trans('presentation.receive_audit') }}</h2>
            <p>{{ trans('receiving_screen.history_help') }}</p>
        </div>
        <div class="box-body">
            <form action="{{ route('hardware.receive.index') }}" method="get" class="receiving-filters" role="search">
                <input type="hidden" name="sample" value="1">
                <div>
                    <label class="sr-only" for="receipt-history-search">{{ trans('receiving_screen.search') }}</label>
                    <input id="receipt-history-search" name="q" value="{{ $search }}" class="form-control" placeholder="{{ trans('receiving_screen.search') }}" maxlength="200" data-no-field-ui>
                </div>
                <details class="receiving-date" @if (!empty($filters['from']) || !empty($filters['to'])) open @endif>
                    <summary>{{ trans('receiving_screen.date_range') }}</summary>
                    <div>
                        <label for="receipt-from">{{ trans('receiving_screen.from') }}</label>
                        <input type="date" id="receipt-from" name="from" class="form-control" value="{{ $filters['from'] ?? '' }}" data-no-field-ui>
                        <label for="receipt-to">{{ trans('receiving_screen.to') }}</label>
                        <input type="date" id="receipt-to" name="to" class="form-control" value="{{ $filters['to'] ?? '' }}" data-no-field-ui>
                    </div>
                </details>
                <div>
                    <label class="sr-only" for="receipt-location">{{ trans('general.location') }}</label>
                    <select id="receipt-location" name="location" class="form-control" data-no-field-ui>
                        <option value="">{{ trans('receiving_screen.all_locations') }}</option>
                        @foreach ($locations as $location)
                            <option value="{{ $location }}" @selected(($filters['location'] ?? '') === $location)>{{ $location }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="btn btn-default" type="submit"><x-icon type="refresh" /> {{ trans('intake.refresh') }}</button>
            </form>
            <div class="table-responsive">
                <table class="table receiving-table">
                    <thead><tr>
                        <th scope="col">{{ trans('receiving_screen.receipt_reference') }}</th>
                        <th scope="col" aria-sort="descending">{{ trans('presentation.receive_datetime') }} <span aria-hidden="true">↓</span></th>
                        <th scope="col">{{ trans('receiving_screen.received_by') }}</th>
                        <th scope="col" class="receiving-number">{{ trans('general.assets') }}</th>
                        <th scope="col">{{ trans('general.location') }}</th>
                        <th scope="col">{{ trans('receiving_screen.action') }}</th>
                    </tr></thead>
                    <tbody>
                    @forelse ($batches as $batch)
                        @php
                            $reference = $batch->reference;
                            $url = route('hardware.receive.index', $query + ['receipt' => $reference]).'#sample-receipt';
                            $time = \Carbon\Carbon::parse($batch->created_at);
                        @endphp
                        <tr>
                            <th scope="row"><a href="{{ $url }}">{{ $reference }}</a></th>
                            <td><time datetime="{{ $time->toIso8601String() }}">{{ $time->translatedFormat('d M Y, H:i') }}</time></td>
                            <td>{{ $batch->receiver_name }}</td>
                            <td class="receiving-number"><strong>{{ number_format($batch->item_count) }}</strong></td>
                            <td>{{ $batch->location_name ?? trans('presentation.receive_existing_locations') }}</td>
                            <td><a href="{{ $url }}">{{ trans('receiving_screen.view_receipt') }}<span class="sr-only"> {{ $reference }}</span></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6">{{ trans(count($query) > 1 ? 'presentation.receive_search_empty' : 'presentation.receive_history_empty') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if ($batches->total())
                <div class="receiving-history-footer">
                    <span>{{ trans_choice('receiving_screen.receipt_count', $batches->total()) }}</span>
                    <div>
                        @if ($batches->onFirstPage())
                            <button type="button" class="btn btn-default btn-sm" aria-label="{{ trans('receiving_screen.previous_page') }}" disabled>‹</button>
                        @else
                            <a href="{{ $batches->previousPageUrl() }}" class="btn btn-default btn-sm" aria-label="{{ trans('receiving_screen.previous_page') }}">‹</a>
                        @endif
                        <span>{{ trans('receiving_screen.page', ['current' => $batches->currentPage(), 'last' => $batches->lastPage()]) }}</span>
                        @if ($batches->hasMorePages())
                            <a href="{{ $batches->nextPageUrl() }}" class="btn btn-default btn-sm" aria-label="{{ trans('receiving_screen.next_page') }}">›</a>
                        @else
                            <button type="button" class="btn btn-default btn-sm" aria-label="{{ trans('receiving_screen.next_page') }}" disabled>›</button>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </section>
    @if ($sampleReceipt)
        <section id="sample-receipt" class="box box-default receiving-card">
            <div class="box-header"><h2 class="box-title">{{ $sampleReceipt->reference }}</h2> <span class="receiving-sample">{{ trans('receiving_screen.sample') }}</span></div>
            <div class="box-body">
                <p>{{ $sampleReceipt->receiver_name }} · {{ $sampleReceipt->location_name }}</p>
                <ul class="receiving-tags">@foreach ($sampleReceipt->asset_tags as $tag)<li>{{ $tag }}</li>@endforeach</ul>
            </div>
        </section>
    @endif
    <p class="receiving-note">{{ trans('receiving_screen.history_note') }}</p>
</div>
@stop
