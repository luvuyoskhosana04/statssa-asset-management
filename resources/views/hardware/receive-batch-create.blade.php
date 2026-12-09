@extends('layouts/default')
@section('title'){{ trans('presentation.receive_assets_title') }} @parent @stop
@push('css')<link rel="stylesheet" href="{{ asset('css/asset-intake.css') }}?v=22">@endpush
@section('content')
@php
    $copy = collect(['undo_help', 'receive_progress', 'receive_remaining', 'receive_extra', 'complete_receiving', 'delivery_dates_error', 'tag_scan_placeholder', 'barcode', 'added', 'duplicate', 'removed', 'invalid_barcode', 'saving', 'retry', 'remove_for', 'barcode_for', 'manual_added', 'draft_restored', 'draft_corrupt', 'scan_ready', 'scan_resume', 'missing_status', 'save', 'empty_barcode', 'exists', 'checking', 'check_failed', 'awaiting_title', 'received_title', 'original_prompt', 'tag_prompt', 'tag_target', 'add_serial', 'apply_tag', 'finish_entry', 'order_details_empty', 'order_details_loading', 'order_details_error', 'tag_label', 'serial_placeholder', 'serial_received', 'tag_unavailable', 'apply_settings', 'change_settings', 'received_count', 'tagged', 'same_barcode', 'unfinished', 'review', 'select_tag', 'update_received', 'legacy_restored', 'tagged_status', 'replace_tag'])->mapWithKeys(fn ($key) => [$key => trans('intake.'.$key)])->all();
    $scannerCopy = ['input_ready' => trans('intake.scanner_input_ready'), 'input_paused' => trans('intake.scanner_input_paused'), 'generic_name' => trans('intake.scanner_generic_name'), 'ready' => trans('intake.scanner_ready_named'), 'paused' => trans('intake.scanner_paused_named'), 'disconnected' => trans('intake.scanner_disconnected'), 'checking' => trans('intake.scanner_checking'), 'unidentified' => trans('intake.scanner_unidentified'), 'unsupported' => trans('intake.scanner_unsupported'), 'blocked' => trans('intake.scanner_blocked'), 'keyboard_help' => trans('intake.scanner_keyboard_help'), 'pause_help' => trans('intake.scanner_pause_help'), 'disconnect_help' => trans('intake.scanner_disconnect_help'), 'blocked_help' => trans('intake.scanner_blocked_help')];
    $copy += collect(['receive_batch_limit', 'receive_draft_count', 'receive_error', 'receive_remove_item'])->mapWithKeys(fn ($key) => [$key => trans('presentation.'.$key)])->all();
@endphp
<div id="receiving-workspace" class="barcode-intake" data-scanner-copy="{{ json_encode($scannerCopy) }}" data-saved-draft="{{ json_encode($savedDraft) }}" data-check="{{ route('hardware.receive.check-barcode') }}" data-order-details="{{ route('hardware.receive.order-details') }}" data-store="{{ route('hardware.receive.new-batches.store') }}" data-return="{{ route('hardware.receive.index') }}" data-copy="{{ json_encode($copy) }}" data-conditions="{{ json_encode($conditionLabels) }}" data-model-ids="{{ json_encode($models->modelKeys()) }}">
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
                            <option value="" disabled hidden @selected($defaultStatus === null)>{{ trans('general.select_statuslabel') }}</option>
                            @foreach ($outcomes as $statusId => $label)
                                <option value="{{ $statusId }}" @selected($statusId === $defaultStatus)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <div class="ui-field-shell">
                            <label class="ui-field-inset-label" for="receive-expected">{{ trans('intake.expected_items') }}</label>
                            <input id="receive-expected" type="number" readonly class="form-control ui-field-control">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="receive-office">{{ trans('intake.receiving_office') }}</label>
                        <select id="receive-office" class="form-control" required>
                            <option value="">{{ trans('intake.choose_receiving_office') }}</option>
                            @foreach ($offices as $office)
                                <option value="{{ $office->id }}" data-department="{{ $officeDetails[$office->id]['department'] ?? '' }}" data-official="{{ $officeDetails[$office->id]['responsible_employee_number'] ?? '' }}"
                                    @selected($defaultOffice?->is($office))>{{ $office->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <div class="ui-field-shell">
                            <label class="ui-field-inset-label" for="receive-officer">{{ trans('intake.received_by') }}</label>
                            <input id="receive-officer" class="form-control ui-field-control" readonly
                                value="{{ auth()->user()->display_name }}{{ filled(auth()->user()->employee_num) ? ' · '.auth()->user()->employee_num : '' }}">
                        </div>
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
                    <details class="intake-order-details">
                        <summary>{{ trans('intake.order_details') }}</summary>
                        <p class="help-block">{{ trans('intake.order_details_help') }}</p>
                        <p id="receive-order-feedback" class="help-block" role="status" hidden></p>
                        <div class="intake-settings-fields">
                            <div class="form-group">
                                <div class="ui-field-shell is-select-field">
                                    <label class="ui-field-inset-label" for="receive-model">{{ trans('intake.model') }}</label>
                                    <select id="receive-model" class="form-control ui-field-control" disabled>
                                        <option value="">{{ trans('intake.choose_model') }}</option>
                                    </select>
                                </div>
                            </div>
                            <div class="form-group">
                                <div class="ui-field-shell">
                                    <label class="ui-field-inset-label" for="receive-supplier">{{ trans('intake.supplier') }}</label>
                                    <input id="receive-supplier" class="form-control ui-field-control" readonly>
                                </div>
                            </div>
                            <div class="form-group">
                                <div class="ui-field-shell intake-native-date">
                                    <label class="ui-field-inset-label" for="receive-purchase-date">{{ trans('intake.purchase_date') }}</label>
                                    <input id="receive-purchase-date" type="date" class="form-control ui-field-control" readonly>
                                </div>
                            </div>
                            <div class="form-group">
                                <div class="ui-field-shell">
                                    <label class="ui-field-inset-label" for="receive-unit-price">{{ trans('intake.unit_price') }}</label>
                                    <input id="receive-unit-price" class="form-control ui-field-control" readonly>
                                </div>
                            </div>
                        </div>
                    </details>
                </fieldset>
                <div class="intake-settings-footer">
                    <p class="help-block">{{ trans('intake.batch_settings_help') }}</p>
                    <button type="button" id="receive-settings-toggle" class="btn btn-default intake-compact-action" aria-controls="receive-settings-fields">{{ trans('intake.apply_settings') }}</button>
                </div>
            </div>
        </section>

        <section class="box box-default">
            <div class="box-header with-border">
                <h2 class="box-title">{{ trans('intake.delivery_details') }}</h2>
            </div>
            <div class="box-body">
                <p class="help-block">{{ trans('intake.delivery_help') }}</p>
                <div class="intake-settings-fields intake-delivery-fields">
                    <div class="form-group">
                        <label for="receive-invoice-number">{{ trans('intake.invoice_number') }}</label>
                        <input id="receive-invoice-number" class="form-control" maxlength="191">
                    </div>
                    @foreach (['delivery_date', 'warranty_start', 'warranty_end'] as $field)
                        <div class="form-group">
                            <div class="ui-field-shell intake-native-date">
                                <label class="ui-field-inset-label" for="receive-{{ str_replace('_', '-', $field) }}">{{ trans('intake.'.$field) }} {{ trans('presentation.field_optional') }}</label>
                                <input id="receive-{{ str_replace('_', '-', $field) }}" type="date" class="form-control ui-field-control">
                            </div>
                        </div>
                    @endforeach
                    <div class="form-group">
                        <label for="receive-condition">{{ trans('presentation.receive_condition') }}</label>
                        <select id="receive-condition" class="form-control" required>
                            <option value="">{{ trans('presentation.receive_choose_condition') }}</option>
                            @foreach ($conditions as $condition)
                                <option value="{{ $condition }}">{{ $conditionLabels[$condition] }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="intake-delivery-footer">
                    <p class="help-block">{{ trans('intake.received_on_completion') }}</p>
                </div>
            </div>
        </section>

        <section class="box box-default">
            <div class="box-header with-border">
                <h2 class="box-title">{{ trans('intake.destination_title') }}</h2>
            </div>
            <div class="box-body">
                <p class="help-block">{{ trans('intake.destination_help') }}</p>
                <div class="intake-settings-fields intake-delivery-fields">
                    <div class="form-group">
                        <label for="receive-destination">{{ trans('intake.destination') }}</label>
                        <select id="receive-destination" class="form-control" required>
                            <option value="location">{{ trans('intake.destination_location') }}</option>
                            <option value="end_user">{{ trans('intake.destination_end_user') }}</option>
                        </select>
                    </div>
                    @foreach (['department', 'responsible_employee_number', 'custodian', 'personnel_number'] as $field)
                        <div class="form-group" @if (in_array($field, ['custodian', 'personnel_number'])) data-receive-end-user hidden @endif>
                            <label for="receive-{{ str_replace('_', '-', $field) }}">{{ trans('intake.'.($field === 'custodian' ? 'delivery_custodian' : $field)) }}</label>
                            <input id="receive-{{ str_replace('_', '-', $field) }}" class="form-control" maxlength="191"
                                @if (in_array($field, ['custodian', 'personnel_number'])) disabled
                                @else readonly placeholder="{{ trans('presentation.receive_not_recorded') }}"
                                @endif>
                        </div>
                    @endforeach
                </div>
                <div class="intake-delivery-footer" data-receive-end-user hidden>
                    <label><input id="receive-delivery-confirmed" type="checkbox" disabled> {{ trans('intake.delivery_confirmed') }}</label>
                </div>
            </div>
        </section>

        <div class="intake-session-grid intake-receiving-flow">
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
                    </ol>
                    <div id="receive-message" class="alert alert-info" role="status" aria-live="polite" hidden></div>
                    <p id="receive-tag-target" class="intake-tag-target" hidden></p>
                    <div class="form-group intake-scan-field">
                        <div class="ui-field-shell">
                            <label class="ui-field-inset-label" for="receive-barcode" id="receive-scan-label">{{ trans('intake.original_prompt') }}</label>
                            <input id="receive-barcode" class="form-control ui-field-control" data-no-field-ui autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="255" aria-describedby="receive-tag-target receive-scanner-hint" placeholder="{{ trans('intake.serial_placeholder') }}">
                        </div>
                        <button type="button" id="receive-add-code" class="btn btn-primary" disabled>{{ trans('intake.add_serial') }}</button>
                    </div>
                    <p id="receive-scanner-hint" class="help-block intake-entry-help">{{ trans('intake.scanner_input_help') }}</p>
                    <p class="help-block intake-scanner-help" id="receive-scanner-status-help"></p>
                    <div id="receive-pending-results" class="table-responsive" hidden>
                        <table class="table intake-pending-table">
                            <thead><tr><th scope="col">{{ trans('intake.barcode') }}</th><th scope="col">{{ trans('button.actions') }}</th></tr></thead>
                            <tbody id="receive-pending-log"></tbody>
                        </table>
                    </div>
                    <button type="button" class="btn btn-default intake-compact-action" id="receive-manual-open" hidden>{{ trans('intake.add_asset') }}</button>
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
                    <div class="intake-scanner-controls">
                        <span id="receive-count" class="intake-session-count" role="status"></span>
                        <button id="receive-undo" class="btn btn-default intake-compact-action" type="button" hidden>{{ trans('intake.undo_last') }}</button>
                    </div>
                </div>
                <div class="box-body">
                    <div class="table-responsive">
                        <table class="table table-striped intake-draft-table">
                            <thead><tr><th scope="col">{{ trans('intake.barcode') }}</th><th scope="col">{{ trans('intake.pending_tag_column') }}</th><th scope="col">{{ trans('intake.invoice_number') }}</th><th scope="col">{{ trans('intake.delivery_date') }}</th><th scope="col">{{ trans('intake.warranty') }}</th><th scope="col">{{ trans('presentation.receive_condition') }}</th><th scope="col">{{ trans('intake.room_or_custodian') }}</th><th scope="col">{{ trans('intake.scan_step_result') }}</th></tr></thead>
                            <tbody id="receive-log"></tbody>
                        </table>
                    </div>
                    <p id="receive-remaining" class="help-block" hidden></p>
                    <p id="receive-empty" class="intake-empty">{{ trans('intake.empty') }}</p>
                </div>
            </section>
        </div>

        <div class="intake-draft-footer" id="receive-session-actions" hidden>
            <a href="{{ route('hardware.receive.index') }}" class="btn btn-default" id="receive-cancel">{{ trans('button.cancel') }}</a>
            <div class="intake-save-actions">
                <button class="btn btn-primary receive-save-batch" type="submit" disabled>{{ trans('intake.complete_receiving') }}</button>
            </div>
            <p class="help-block intake-draft-note">{{ trans('intake.review_before_saving') }}</p>
        </div>
    </form>
</div>
<div class="modal fade" id="receive-manual-modal" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="receive-manual-heading"><div class="modal-dialog"><div class="modal-content"><form id="receive-manual-form" novalidate><div class="modal-header"><h2 class="modal-title" id="receive-manual-heading">{{ trans('intake.add_manual') }}</h2></div><div class="modal-body"><p id="receive-manual-error" class="alert alert-danger" role="alert" hidden></p><div class="form-group"><label for="receive-manual-barcode">{{ trans('intake.barcode') }}</label><input type="text" class="form-control" id="receive-manual-barcode" maxlength="255" autocomplete="off" aria-describedby="receive-manual-error" required></div></div><div class="modal-footer"><button class="btn btn-default" type="button" data-dismiss="modal">{{ trans('button.cancel') }}</button><button class="btn btn-primary" type="submit">{{ trans('intake.add_draft') }}</button></div></form></div></div></div>
<div class="modal fade" id="receive-discard-modal" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="receive-discard-heading"><div class="modal-dialog"><div class="modal-content"><div class="modal-header"><h2 class="modal-title" id="receive-discard-heading">{{ trans('intake.cancel_title') }}</h2></div><div class="modal-body"><p>{{ trans($savedDraft ? 'intake.cancel_saved_help' : 'intake.cancel_help') }}</p></div><div class="modal-footer"><button class="btn btn-default" type="button" data-dismiss="modal">{{ trans('presentation.receive_keep_editing') }}</button><button class="btn btn-default" type="button" id="receive-discard">{{ trans('intake.cancel_without_saving') }}</button></div></div></div></div>
@stop
@section('moar_scripts')<script src="{{ asset('js/asset-intake.js') }}?v=24" nonce="{{ csrf_token() }}"></script><script src="{{ asset('js/receiving-scanner-status.js') }}?v=2" nonce="{{ csrf_token() }}"></script>@stop
