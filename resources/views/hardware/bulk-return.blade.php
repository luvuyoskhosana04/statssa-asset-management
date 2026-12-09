@extends('layouts/default')
@section('title'){{ trans('bulk_checkin.title') }} @parent @stop
@push('css')<link rel="stylesheet" href="{{ asset('css/bulk-checkin.css') }}?v=1">@endpush
@section('content')
<div id="bulk-checkin" class="bulk-return-workspace">
    <div id="bci-feedback" role="status" aria-live="polite"></div>
    <div class="bci-layout">
        <div class="bci-main">
            <section class="bci-card">
                <h2>{{ trans('bulk_checkin.receiving') }}</h2>
                <div class="bci-grid">
                    <div><label for="bci-office">{{ trans('bulk_checkin.office') }} <span aria-hidden="true">*</span></label><select id="bci-office" class="form-control" required></select></div>
                    <div><label for="bci-room">{{ trans('bulk_checkin.room') }} ({{ trans('bulk_checkin.optional') }})</label><select id="bci-room" class="form-control"></select></div>
                </div>
                <p class="bci-muted">{{ trans('bulk_checkin.office_hint') }}</p>
            </section>
            <section class="bci-card">
                <h2>{{ trans('bulk_checkin.scan_heading') }}</h2>
                <div class="bci-grid">
                    @can('checkin', \App\Models\Asset::class)
                    <form id="bci-scan-form">
                        <label for="bci-tags">{{ trans('bulk_checkin.scan_label') }}</label>
                        <div class="bci-input-action"><textarea id="bci-tags" rows="2" maxlength="100000" class="form-control" placeholder="{{ trans('bulk_checkin.scan_placeholder') }}" autocomplete="off"></textarea><button class="btn btn-default" type="submit">{{ trans('bulk_checkin.add') }}</button></div>
                        <p class="bci-muted">{{ trans('bulk_checkin.scan_hint') }}</p>
                    </form>
                    @else
                    <form id="bci-scan-form" hidden><textarea id="bci-tags"></textarea></form>
                    @endcan
                    @can('view', \App\Models\User::class)
                    <form id="bci-person-form">
                        <label for="bci-person">{{ trans('bulk_checkin.person_label') }}</label>
                        <div class="bci-input-action"><input id="bci-person" placeholder="{{ trans('bulk_checkin.person_placeholder') }}" class="form-control" maxlength="255" autocomplete="off"><button class="btn btn-default" type="submit">{{ trans('bulk_checkin.find') }}</button></div>
                        <p class="bci-muted">{{ trans('bulk_checkin.person_hint') }}</p>
                    </form>
                    @endcan
                </div>
            </section>
            <div id="bci-errors" role="alert"></div>
            <div id="bci-items"></div>
            <div id="bci-result" aria-live="polite"></div>
        </div>
        <aside class="bci-card bci-summary" aria-label="{{ trans('bulk_checkin.summary') }}">
            <h2>{{ trans('bulk_checkin.summary') }}</h2>
            <div id="bci-summary" aria-live="polite"></div>
            <p class="bci-muted">{{ trans('bulk_checkin.draft_notice') }}</p>
            <div class="bci-summary-actions"><button type="button" id="bci-clear" class="btn btn-default">{{ trans('bulk_checkin.clear') }}</button><button type="button" id="bci-finalize" class="btn btn-primary" disabled>{{ trans('bulk_checkin.confirm') }}</button></div>
        </aside>
    </div>
</div>
<script type="application/json" id="bci-config">{!! json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
@stop
@section('moar_scripts')<script src="{{ asset('js/bulk-checkin.js') }}?v=1" nonce="{{ csrf_token() }}"></script>@stop
