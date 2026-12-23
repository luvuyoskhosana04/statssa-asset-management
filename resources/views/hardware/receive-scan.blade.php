@extends('layouts/default')
@section('title'){{ trans('presentation.receive_assets_title') }}@stop
@push('css')<link rel="stylesheet" href="{{ asset('css/asset-intake.css') }}?v=36">@endpush
@section('header_right')
    <button type="button" form="receiving-asset" id="receiving-finish" class="btn btn-default">{{ trans('receiving_screen.finish') }}</button>
@stop
@section('content')
@php
    $countKey = $sample ? 'receiving_screen.received_count' : 'receiving_screen.queued_count';
    $historyUrl = route('hardware.receive.index', $sample ? ['sample' => 1] : []);
    $strings = [
        'one' => trans_choice($countKey, 1, ['count' => '{count}']),
        'many' => trans_choice($countKey, 2, ['count' => '{count}']),
        'duplicate' => trans('receiving_screen.duplicate'),
        'added' => trans('receiving_screen.added'),
        'saveError' => trans('receiving_screen.save_error'),
        'discardInput' => trans('receiving_screen.discard_input'),
        'limit' => trans('presentation.receive_batch_limit'),
    ];
@endphp
<div id="receiving-screen" class="receiving-screen" data-sample="{{ (int) $sample }}" data-history="{{ $historyUrl }}"
    data-store="{{ route($sample ? 'hardware.receive.sample' : 'hardware.receive.new-batches.store') }}" data-check="{{ route('hardware.receive.check-barcode') }}"
    data-status="{{ $defaultStatus }}" data-request="{{ (string) \Illuminate\Support\Str::uuid() }}" data-copy="{{ json_encode($strings) }}">
    <div class="receiving-intro">
        <p>{{ trans('receiving_screen.receive_intro') }} @if ($sample)<span class="receiving-sample">{{ trans('receiving_screen.sample') }}</span>@endif</p>
    </div>
    <form id="receiving-asset">
        <section class="box box-default receiving-card">
            <div class="box-header receiving-details-heading">
                <h2 class="box-title">{{ trans('receiving_screen.details') }}</h2>
                <span>{{ trans('receiving_screen.reference') }}: <strong>{{ $sample ? 'RCV-20261130-004' : trans('receiving_screen.pending_reference') }}</strong></span>
                <span>{{ trans('receiving_screen.received_by') }}: <strong>{{ $sample ? 'Admin User' : auth()->user()->display_name }}</strong></span>
            </div>
            <div class="box-body">
                <div class="receiving-detail-fields">
                    <div>
                        <label for="receiving-order">{{ trans('presentation.receive_order') }}</label>
                        <input id="receiving-order" class="form-control" data-hide-optional-label maxlength="191" value="{{ $sample ? 'ORD-2026-1042' : '' }}">
                    </div>
                    <div>
                        <label for="receiving-location">{{ trans('receiving_screen.receiving_location') }}</label>
                        <select id="receiving-location" class="form-control" required>
                            <option value="">{{ trans('intake.choose_receiving_office') }}</option>
                            @foreach ($locationGroups as $group => $locations)
                                <optgroup label="{{ $group }}">
                                    @foreach ($locations as $location)
                                        <option value="{{ $location['id'] }}" @selected($location['id'] == $defaultOffice)>{{ $location['name'] }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    </div>
                </div>
                <p class="receiving-note">{{ trans('receiving_screen.session_context') }}</p>
            </div>
        </section>
        <div class="receiving-workspace-grid">
            <section class="box box-default receiving-card">
                <div class="box-header"><h2 class="box-title">{{ trans('receiving_screen.scan_confirm') }}</h2></div>
                <div class="box-body">
                    <div class="receiving-entry-fields">
                        <label for="receiving-model"><x-icon type="model" /> {{ trans('receiving_screen.asset_model') }}</label>
                        <select id="receiving-model" class="form-control" data-no-field-ui required>
                            @unless ($sample)<option value="">{{ trans('general.select_model') }}</option>@endunless
                            @foreach ($models as $model)
                                <option value="{{ $model->id }}">{{ $model->name }}</option>
                            @endforeach
                        </select>
                        <label for="receiving-serial"><x-icon type="hashtag" /> {{ trans('receiving_screen.serial') }}</label>
                        <input id="receiving-serial" class="form-control" data-no-field-ui autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="255" placeholder="{{ trans('intake.serial_placeholder') }}" value="{{ $sample ? 'DL7450-003' : '' }}" required>
                        <label for="receiving-barcode"><x-icon type="labels" /> {{ trans('receiving_screen.barcode') }}</label>
                        <input id="receiving-barcode" class="form-control" data-no-field-ui autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="255" placeholder="{{ trans('intake.tag_scan_placeholder') }}" value="{{ $sample ? 'SSA000903' : '' }}" required>
                        <div class="receiving-condition-label">
                            <label for="receiving-condition">{{ trans('presentation.receive_condition') }}</label>
                            <button type="button" class="receiving-field-help" aria-label="{{ trans('receiving_screen.condition_help_label') }}"
                                data-tooltip="true" data-placement="top" data-title="{{ trans('receiving_screen.condition_help') }}"><x-icon type="info-circle" /></button>
                        </div>
                        <div>
                            <select id="receiving-condition" class="form-control" data-no-field-ui aria-describedby="receiving-condition-help" required>
                                <option value="">{{ trans('presentation.receive_choose_condition') }}</option>
                                @foreach ($conditions as $value => $label)
                                    <option value="{{ $value }}" @selected($sample && $value === 'good')>{{ $label }}</option>
                                @endforeach
                            </select>
                            <span id="receiving-condition-help" class="sr-only">{{ trans('receiving_screen.condition_help') }}</span>
                        </div>
                        <label for="receiving-notes"><x-icon type="notes" /> {{ trans('receiving_screen.notes') }}</label>
                        <textarea id="receiving-notes" class="form-control" data-no-field-ui maxlength="5000" rows="3">{{ $sample ? 'Packaging intact; no visible damage.' : '' }}</textarea>
                        <div class="receiving-entry-actions">
                            <button type="submit" id="receiving-confirm" class="btn btn-primary" @disabled(!$sample && !$defaultStatus)>{{ trans('receiving_screen.confirm') }}</button>
                            <button type="button" id="receiving-clear" class="btn btn-link">{{ trans('receiving_screen.clear') }}</button>
                        </div>
                    </div>
                    <p class="receiving-note">{{ trans($sample ? 'receiving_screen.confirm_help' : 'receiving_screen.live_confirm_help') }}</p>
                    <p id="receiving-error" class="alert alert-danger" role="alert" @if ($sample || $defaultStatus) hidden @endif>{{ !$sample && !$defaultStatus ? trans('receiving_screen.available_status_required') : '' }}</p>
                    <p id="receiving-feedback" class="sr-only" role="status"></p>
                </div>
            </section>
            <section class="box box-default receiving-card">
                <div class="box-header receiving-session-heading">
                    <h2 class="box-title">{{ trans($sample ? 'receiving_screen.confirmed' : 'receiving_screen.queued') }}</h2>
                    <span id="receiving-count" class="receiving-count">{{ trans_choice($countKey, $sample ? 2 : 0) }}</span>
                </div>
                <div class="box-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover receiving-table">
                            <thead><tr><th scope="col">{{ trans('presentation.receive_new_tag') }}</th><th scope="col">{{ trans('receiving_screen.serial') }}</th><th scope="col">{{ trans('presentation.receive_condition') }}</th><th scope="col">{{ trans('receiving_screen.time') }}</th></tr></thead>
                            <tbody id="receiving-rows">
                                @if ($sample)
                                    @foreach ([['SSA000901', 'DL7450-001', '14:31'], ['SSA000902', 'DL7450-002', '14:33']] as [$tag, $serial, $time])
                                        <tr data-tag="{{ $tag }}" data-serial="{{ $serial }}"><th scope="row"><span class="receiving-check" aria-hidden="true">✓</span> {{ $tag }}</th><td>{{ $serial }}</td><td>{{ $conditions['good'] }}</td><td><time>{{ $time }}</time></td></tr>
                                    @endforeach
                                @endif
                            </tbody>
                        </table>
                    </div>
                    @unless ($sample)<p id="receiving-empty" class="receiving-note">{{ trans('receiving_screen.empty') }}</p>@endunless
                    <p class="receiving-note receiving-save-note">{{ trans($sample ? 'receiving_screen.confirmed_help' : 'receiving_screen.queued_help') }}</p>
                </div>
            </section>
        </div>
    </form>
    <p class="receiving-note">{{ trans('receiving_screen.finish_help') }} @if ($sample){{ trans('receiving_screen.sample_help') }}@endif</p>
</div>
@stop
@section('moar_scripts')<script src="{{ asset('js/receiving-screen.js') }}?v=1" nonce="{{ csrf_token() }}"></script>@stop
