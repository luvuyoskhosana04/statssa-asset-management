{{-- Action URL is set per-click by snipeit.js from the trigger button's
     data-adjust-url. See snipeit_modals.js's .adjust-quantity delegated
     handler. --}}
<x-modals
    id="adjustQuantityModal"
    stacked
    :submit_label="trans('presentation.adjust_save')"
    form_attrs='id="adjustQuantityForm" enctype="multipart/form-data" data-required-only'
>
    <x-slot:header>
        <h4 class="modal-title" id="adjustQuantityModalLabel">
            {{ trans('general.adjust_quantity') }}
            <small class="adjust-quantity-item-name text-muted"></small>
        </h4>
    </x-slot:header>

    @php
        $quantityAdjustmentCopy = [
            'invalid' => trans('presentation.adjust_invalid'),
            'exceeds' => trans('presentation.adjust_exceeds'),
            'audit' => trans('presentation.adjust_audit_help'),
            'reason' => trans('presentation.adjust_reason_placeholder'),
            'quantity' => trans('presentation.adjust_quantity_placeholder'),
            'purchase_details' => trans('presentation.adjust_details'),
            'adjustment_details' => trans('presentation.adjust_date_attachment'),
            'close' => trans('general.close'),
        ];
    @endphp
    <div class="quantity-balance" data-adjust-copy="{{ json_encode($quantityAdjustmentCopy) }}">
        <div><span>{{ trans('presentation.adjust_available_now') }}</span><strong class="adjust-quantity-available"></strong></div>
        <div aria-live="polite" aria-atomic="true">
            <span>{{ trans('presentation.adjust_available_after') }}</span>
            <strong id="adjustQuantityAfter" hidden></strong>
            <span id="adjustQuantityAfterHint">{{ trans('presentation.adjust_preview_hint') }}</span>
        </div>
    </div>
    <div class="quantity-adjust-modes" role="group" aria-label="{{ trans('presentation.adjust_mode') }}">
        <button type="button" data-adjust-mode="add" aria-pressed="true">{{ trans('presentation.adjust_add') }}</button>
        <button type="button" data-adjust-mode="remove" aria-pressed="false">{{ trans('presentation.adjust_remove') }}</button>
        <button type="button" data-adjust-mode="audit" aria-pressed="false">{{ trans('presentation.adjust_audit') }}</button>
    </div>
    {{-- min is populated by snipeit.js when the modal opens (–available).
         The browser stepper then refuses to go below and the built-in
         constraint-validation message surfaces if a user types past it.
         Zero is a valid input: it produces an audit-only QuantityAdjust
         log entry with no qty change so users can record a physical
         count against the current DB value. --}}
    <x-form.row
        id="adjustQuantityAmount"
        name="amount"
        type="number"
        :label="trans('presentation.adjust_change')"
        :help_text="trans('presentation.adjust_units_help')"
        required
    />

    <p class="quantity-adjust-feedback" id="adjustQuantityFeedback" role="status" hidden></p>
    <x-form.row
        id="adjustQuantityNote"
        name="note"
        type="textarea"
        :rows="3"
        :label="trans('general.adjust_quantity_note')"
        :help_text="trans('presentation.adjust_reason_help')"
        required
    />

    <details class="quantity-record-details" id="adjustQuantityDetails">
        <summary id="adjustQuantityDetailsHeading">{{ trans('presentation.adjust_details') }}</summary>
        <div class="quantity-record-body">
    {{-- Acquisition-only fields (order_number, supplier, unit cost,
         currency). Shown for positive qty changes and hidden by snipeit.js
         when the amount is 0 or negative. Those cases are corrections or
         losses rather than purchases, so purchase metadata doesn't apply. --}}
    <div id="adjustQuantityAcquisitionFields">
        <x-form.row
            id="adjustQuantityOrder"
            name="order_number"
            :label="trans('general.order_number')"
        />

        {{-- Inlined js-data-ajax select instead of x-input.supplier-select
             because that component wraps its markup in x-form.row's
             horizontal-form scaffold (col-md-3 label + col-md-7 input),
             which fights the stacked form-group layout used across this
             modal. snipeit.js auto-initializes any .js-data-ajax select. --}}
        <x-form.row name="supplier_id" :label="trans('general.supplier')">
            <x-slot:input>
                <select
                    class="js-data-ajax form-control"
                    data-endpoint="suppliers"
                    data-placeholder="{{ trans('general.select_supplier') }}"
                    name="supplier_id"
                    id="adjustQuantitySupplier"
                    style="width: 100%"
                    aria-label="{{ trans('general.supplier') }}"
                >
                    <option value=""></option>
                </select>
            </x-slot:input>
        </x-form.row>
    </div>

    {{-- Label swaps between "Purchase Date" (positive qty) and "Date" (0
         or negative) via snipeit.js reading data-label-*. Custom label
         markup passed through the labelHtml slot. Pre-populated with today
         because most adjust events happen the day they are recorded.
         Snipeit.js resets to today on every modal open so a stale date
         can't bleed across sessions. --}}
    <x-form.row name="purchase_date" id="adjustQuantityPurchaseDate" type="datepicker" :end_date="'0d'" :default="now()->toDateString()">
        <x-slot:labelHtml>
            <label
                for="adjustQuantityPurchaseDate"
                id="adjustQuantityPurchaseDateLabel"
                data-label-purchase="{{ trans('general.purchase_date') }}"
                data-label-generic="{{ trans('general.date') }}"
            >{{ trans('general.purchase_date') }}</label>
        </x-slot:labelHtml>
    </x-form.row>

    {{-- Unit cost + currency side by side. Bootstrap 3 input-group doesn't
         handle a form-control addon cleanly (the addon slot expects a span,
         not a second input), so this uses a plain row / col split instead.
         Currency is editable and left blank on open: pre-filling with the
         system default would assert info we don't have per event (Stats SA Asset Management's
         historical currency handling is squishy already). Placeholder hints
         at the system default without stamping it. --}}
    <div class="row" id="adjustQuantityCostRow">
        <x-form.row class="col-md-8" style="padding-right: 5px;" name="unit_cost" :label="trans('general.unit_cost')">
            <x-slot:input>
                <input
                    type="number"
                    class="form-control"
                    id="adjustQuantityUnitCost"
                    name="unit_cost"
                    step="0.0001"
                    min="0"
                    inputmode="decimal"
                >
            </x-slot:input>
        </x-form.row>
        <x-form.row class="col-md-4" style="padding-left: 5px;" name="currency" :label="trans('presentation.adjust_currency')">
            <x-slot:input>
                <input
                    type="text"
                    class="form-control"
                    id="adjustQuantityCurrency"
                    name="currency"
                    maxlength="10"
                    placeholder="{{ Helper::currencyDisplayLabel($snipeSettings->default_currency) }}"
                >
            </x-slot:input>
        </x-form.row>
    </div>
    {{-- Shown by snipeit.js when the modal opens with pre-populated
         cost/currency from the trigger's data-last-* attrs. Hidden as
         soon as the user edits either field, so it disappears the moment
         the pre-fill stops being authoritative. Custom id overrides
         x-form.help's default "{name}-help" id via the attributes merge
         because snipeit.js queries this exact id. --}}
    <x-form.help name="adjustQuantityCost" id="adjustQuantityCostHint" style="display: none; margin-top: -5px;">
        {{ trans('general.adjust_quantity_prefilled_from_last_order') }}
    </x-form.help>

    {{-- Inlined instead of x-input.file-upload because that component wraps
         its markup in x-form.row's horizontal scaffold. --}}
    <x-form.row name="file" :label="trans('general.file_upload')">
        <x-slot:input>
            <div>
                <label class="btn btn-sm btn-theme" for="adjustQuantityFile">
                    {{ trans('button.select_file') }}
                    <input
                        type="file"
                        name="file"
                        class="js-uploadFile"
                        id="adjustQuantityFile"
                        data-maxsize="{{ \App\Helpers\Helper::file_upload_max_size() }}"
                        accept="{{ config('filesystems.allowed_upload_mimetypes') }}"
                        style="display:none"
                        aria-label="file"
                        aria-hidden="true"
                    >
                </label>
                <span id="adjustQuantityFile-info"></span>
                <x-input.upload-guidance />
            </div>
        </x-slot:input>
    </x-form.row>
        </div>
    </details>
</x-modals>

@once
@push('css')
<link rel="stylesheet" href="{{ asset('css/quantity-adjustment.css') }}?v=5">
@endpush
@push('js')
<script defer src="{{ asset('js/quantity-adjustment.js') }}?v=6" nonce="{{ csrf_token() }}"></script>
@endpush
@endonce
