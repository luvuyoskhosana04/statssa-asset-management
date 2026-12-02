@extends('layouts/default')
@section('title'){{ trans('presentation.receive_assets_title') }} @parent @stop
@push('css')<link rel="stylesheet" href="{{ asset('css/asset-intake.css') }}?v=18">@endpush
@section('content')
@php
    $copy = collect(['tag_scan_placeholder', 'barcode', 'added', 'duplicate', 'removed', 'invalid_barcode', 'saving', 'retry', 'remove_for', 'barcode_for', 'manual_added', 'draft_restored', 'draft_storage_error', 'draft_corrupt', 'scan_ready', 'scan_resume', 'missing_status', 'save', 'empty_barcode', 'draft_saved', 'exists', 'checking', 'check_failed', 'awaiting_title', 'received_title', 'original_prompt', 'tag_prompt', 'tag_label', 'serial_placeholder', 'serial_received', 'tag_unavailable', 'apply_settings', 'change_settings', 'received_count', 'tagged', 'same_barcode', 'unfinished', 'review', 'select_tag', 'update_received', 'legacy_restored', 'tagged_status', 'replace_tag'])->mapWithKeys(fn ($key) => [$key => trans('intake.'.$key)])->all();
    $scannerCopy = ['input_ready' => trans('intake.scanner_input_ready'), 'input_paused' => trans('intake.scanner_input_paused'), 'generic_name' => trans('intake.scanner_generic_name'), 'ready' => trans('intake.scanner_ready_named'), 'paused' => trans('intake.scanner_paused_named'), 'disconnected' => trans('intake.scanner_disconnected'), 'checking' => trans('intake.scanner_checking'), 'unidentified' => trans('intake.scanner_unidentified'), 'unsupported' => trans('intake.scanner_unsupported'), 'blocked' => trans('intake.scanner_blocked'), 'keyboard_help' => trans('intake.scanner_keyboard_help'), 'pause_help' => trans('intake.scanner_pause_help'), 'disconnect_help' => trans('intake.scanner_disconnect_help'), 'blocked_help' => trans('intake.scanner_blocked_help')];
    $copy += collect(['receive_batch_limit', 'receive_draft_count', 'receive_error', 'receive_remove_item'])->mapWithKeys(fn ($key) => [$key => trans('presentation.'.$key)])->all();
@endphp
<div id="receiving-workspace" class="barcode-intake" data-scanner-copy="{{ json_encode($scannerCopy) }}" data-saved-draft="{{ json_encode($savedDraft) }}" data-draft-store="{{ route('hardware.receive.drafts.store') }}" data-draft-delete="{{ url('hardware/receive-tag/drafts') }}" data-check="{{ route('hardware.receive.check-barcode') }}" data-store="{{ route('hardware.receive.new-batches.store') }}" data-return="{{ route('hardware.receive.index') }}" data-draft-key="statssa-receiving-{{ auth()->id() }}-v1" data-copy="{{ json_encode($copy) }}" data-model-ids="{{ json_encode($models->modelKeys()) }}">
    <form id="receive-intake-form" novalidate>
        <section class="box box-default">
            <div class="box-header with-border">
                <h2 class="box-title">{{ trans('intake.batch_settings') }}</h2>
            </div>
            <div class="box-body">
                <fieldset id="receive-settings-fields" class="intake-settings-fields">
                    <legend class="sr-only">{{ trans('intake.batch_settings') }}</legend>
                    <div class="form-group">
                        <label for="receive-order">{{ trans('presentation.receive_order') }}</label>
                        <input id="receive-order" class="form-control" maxlength="191" list="receive-order-options" placeholder="{{ trans('intake.batch_order_placeholder') }}">
                        <datalist id="receive-order-options">
                            @foreach ($orderNumbers as $orderNumber)
                                <option value="{{ $orderNumber }}"></option>
                            @endforeach
                        </datalist>
                    </div>
                    <div class="form-group">
                        <label for="receive-status">{{ trans('intake.batch_outcome') }}</label>
                        <select id="receive-status" class="form-control" required>
                            <option value="">{{ trans('general.select_statuslabel') }}</option>
                            @foreach ($statuses as $status)
                                <option value="{{ $status->id }}" @selected($status->id == $defaultStatus)>{{ $status->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="receive-condition">{{ trans('presentation.receive_condition') }}</label>
                        <select id="receive-condition" class="form-control" required>
                            <option value="">{{ trans('presentation.receive_choose_condition') }}</option>
                            @foreach ($conditions as $condition)
                                <option value="{{ $condition }}">{{ trans('presentation.receive_condition_'.$condition) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="receive-location">{{ trans('general.location') }}</label>
                        <select id="receive-location" class="form-control" required>
                            <option value="">{{ trans('general.unassigned') }}</option>
                            @foreach ($locations as $location)
                                <option value="{{ $location->id }}">{{ $location->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if ($snipeSettings->full_multiple_companies_support && $companies->count() > 1)
                        <div class="form-group">
                            <label for="receive-company">{{ trans('general.company') }}</label>
                            <select id="receive-company" class="form-control" @required(!auth()->user()->hasAccess('superuser'))>
                                <option value="">{{ trans('general.unassigned') }}</option>
                                @foreach ($companies as $company)
                                    <option value="{{ $company->id }}" @selected($company->id === auth()->user()->company_id)>{{ $company->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @else
                        <input type="hidden" id="receive-company" value="{{ $snipeSettings->full_multiple_companies_support ? ($companies->first()?->id ?? '') : '' }}">
                    @endif
                </fieldset>
                <div class="intake-settings-footer">
                    <p class="help-block">{{ trans('intake.batch_settings_help') }}</p>
                    <button type="button" id="receive-settings-toggle" class="btn btn-default intake-compact-action" aria-controls="receive-settings-fields">{{ trans('intake.apply_settings') }}</button>
                </div>
            </div>
        </section>

        <div class="intake-session-grid">
            <section class="box box-default intake-scan-card">
                <div class="box-header with-border intake-scan-heading">
                    <h2 class="box-title">{{ trans('intake.scan_to_receive') }}</h2>
                    <div class="intake-scanner-controls">
                        <span id="receive-scanner-status" class="intake-scanner-status" data-state="checking" role="status" aria-live="polite">{{ trans('intake.scanner_checking') }}</span>
                        <button type="button" id="receive-identify" class="btn btn-default intake-compact-action" hidden>{{ trans('intake.scanner_identify') }}</button>
                        <button type="button" id="receive-resume" class="btn btn-default intake-compact-action" hidden>{{ trans('intake.scan_resume') }}</button>
                    </div>
                </div>
                <div class="box-body">
                    <ol class="intake-scan-steps">
                        <li id="receive-step-serial" aria-current="step">{{ trans('intake.scan_step_serial') }}</li>
                        <li id="receive-step-tag">{{ trans('intake.scan_step_tag') }}</li>
                        <li>{{ trans('intake.scan_step_tagged') }}</li>
                    </ol>
                    <div id="receive-message" class="alert alert-info" role="status" aria-live="polite" hidden></div>
                    <div class="form-group intake-scan-field">
                        <label for="receive-barcode" id="receive-scan-label">{{ trans('intake.original_prompt') }}</label>
                        <input id="receive-barcode" class="form-control intake-barcode" data-no-field-ui autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="255" aria-describedby="receive-scanner-hint" placeholder="{{ trans('intake.serial_placeholder') }}">
                        <span class="sr-only" id="receive-scanner-hint">{{ trans('intake.scanner_input_help') }}</span>
                    </div>
                    <p class="help-block intake-scanner-help" id="receive-scanner-status-help"></p>
                    <div id="receive-pending-results" class="table-responsive" hidden>
                        <table class="table intake-pending-table">
                            <thead><tr><th scope="col">{{ trans('intake.barcode') }}</th><th scope="col">{{ trans('button.actions') }}</th></tr></thead>
                            <tbody id="receive-pending-log"></tbody>
                        </table>
                    </div>
                    <button type="button" class="btn btn-default intake-compact-action" id="receive-manual-open">{{ trans('intake.add_asset') }}</button>
                    <details class="intake-scan-tips">
                        <summary>{{ trans('intake.scan_guide_title') }}</summary>
                        <div class="intake-guide">
                            <div class="intake-scan-animation" aria-hidden="true">
                                <div class="intake-scan-frame"><div class="intake-barcode-art"></div><span class="intake-scan-beam"></span></div>
                            </div>
                            <div class="intake-guide-copy">
                                <ul>
                                    <li>{{ trans('intake.scan_light') }}</li>
                                    <li>{{ trans('intake.scan_integrity') }}</li>
                                    <li>{{ trans('intake.scan_clean') }}</li>
                                </ul>
                            </div>
                        </div>
                    </details>
                </div>
            </section>

            <section class="box box-default receipt-draft-panel">
                <div class="box-header with-border intake-draft-heading">
                    <h2 class="box-title">{{ trans('intake.received_title') }}</h2>
                    <span id="receive-count" class="intake-session-count"></span>
                </div>
                <div class="box-body">
                    <div class="table-responsive">
                        <table class="table table-striped intake-draft-table">
                            <thead><tr><th scope="col">{{ trans('intake.barcode') }}</th><th scope="col">{{ trans('intake.pending_tag_column') }}</th><th scope="col">{{ trans('intake.scan_step_result') }}</th></tr></thead>
                            <tbody id="receive-log"></tbody>
                        </table>
                    </div>
                    <p id="receive-empty" class="intake-empty">{{ trans('intake.empty') }}</p>
                </div>
            </section>
        </div>

        <div class="intake-draft-footer" id="receive-session-actions" hidden>
            <a href="{{ route('hardware.receive.index') }}" class="btn btn-default" id="receive-cancel">{{ trans('button.cancel') }}</a>
            <div class="intake-save-actions">
                <button class="btn btn-default receive-save-later" type="button" disabled>{{ trans('intake.save_later') }}</button>
                <button class="btn btn-primary receive-save-batch" type="submit" disabled>{{ trans('intake.save') }}</button>
            </div>
            <p class="help-block intake-draft-note">{{ trans('intake.save_later_help') }}</p>
        </div>
    </form>
</div>
<div class="modal fade" id="receive-manual-modal" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="receive-manual-heading"><div class="modal-dialog"><div class="modal-content"><form id="receive-manual-form" novalidate><div class="modal-header"><h2 class="modal-title" id="receive-manual-heading">{{ trans('intake.add_manual') }}</h2></div><div class="modal-body"><p id="receive-manual-error" class="alert alert-danger" role="alert" hidden></p><div class="form-group"><label for="receive-manual-barcode">{{ trans('intake.barcode') }}</label><input type="text" class="form-control" id="receive-manual-barcode" maxlength="255" autocomplete="off" aria-describedby="receive-manual-error" required></div></div><div class="modal-footer"><button class="btn btn-default" type="button" data-dismiss="modal">{{ trans('button.cancel') }}</button><button class="btn btn-primary" type="submit">{{ trans('intake.add_draft') }}</button></div></form></div></div></div>
<div class="modal fade" id="receive-discard-modal" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="receive-discard-heading"><div class="modal-dialog"><div class="modal-content"><div class="modal-header"><h2 class="modal-title" id="receive-discard-heading">{{ trans('intake.cancel_title') }}</h2></div><div class="modal-body"><p>{{ trans($savedDraft ? 'intake.cancel_saved_help' : 'intake.cancel_help') }}</p><p id="receive-draft-save-error" class="alert alert-danger" role="alert" hidden></p></div><div class="modal-footer"><button class="btn btn-default" type="button" data-dismiss="modal">{{ trans('presentation.receive_keep_editing') }}</button><button class="btn btn-default" type="button" id="receive-discard">{{ trans('intake.cancel_without_saving') }}</button><button class="btn btn-primary receive-save-later" type="button">{{ trans('intake.save_later') }}</button></div></div></div></div>
@stop
@section('moar_scripts')<script src="{{ asset('js/asset-intake.js') }}?v=17" nonce="{{ csrf_token() }}"></script><script src="{{ asset('js/receiving-scanner-status.js') }}?v=2" nonce="{{ csrf_token() }}"></script>@stop
