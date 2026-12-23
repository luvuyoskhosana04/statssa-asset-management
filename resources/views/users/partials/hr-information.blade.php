@php
    $hr = $user->hr_information ?? [];
    $hasIdNumber = filled($user->getRawOriginal('id_number'));
@endphp

<fieldset class="record-fields user-hr-fields user-field-grid">
    <legend>{{ trans('admin/users/general.hr_information') }}</legend>
    <p class="help-block">{{ trans('admin/users/general.hr_information_help') }}</p>
    <h4>{{ trans('admin/users/general.hr_employee_and_appointment') }}</h4>

    <x-form.row name="hr_information.employment_type" id="employment_type" :label="trans('admin/users/general.employment_type')">
        <x-slot:input>
            <select class="form-control" name="hr_information[employment_type]" id="employment_type">
                <option value="">{{ trans('admin/users/general.employment_not_classified') }}</option>
                @foreach (\App\Models\User::EMPLOYMENT_TYPES as $type)
                    <option value="{{ $type }}" @selected(old('hr_information.employment_type', $hr['employment_type'] ?? null) === $type)>
                        {{ trans('admin/users/general.employment_'.$type) }}
                    </option>
                @endforeach
            </select>
        </x-slot:input>
    </x-form.row>

    <x-form.row name="id_number" :label="trans('admin/users/general.id_number')"
        :help_text="$hasIdNumber ? trans('admin/users/general.id_number_on_file') : null">
        <x-slot:input>
            <input class="form-control" type="password" id="id_number" name="id_number" maxlength="13"
                inputmode="numeric" pattern="[0-9]{13}" autocomplete="new-password"
                placeholder="{{ trans('admin/users/general.id_number_hint') }}">
        </x-slot:input>
        <x-slot:after_input>
            <button class="btn btn-default" type="button" data-id-number-toggle aria-controls="id_number" aria-pressed="false"
                data-reveal-label="{{ trans('admin/users/general.reveal_id_number') }}" data-hide-label="{{ trans('admin/users/general.hide_id_number') }}">
                {{ trans('admin/users/general.reveal_id_number') }}
            </button>
        </x-slot:after_input>
    </x-form.row>

    @if ($hasIdNumber)
        <x-form.checkbox-row name="remove_id_number" :label="trans('admin/users/general.remove_id_number')" />
    @endif

    <x-form.row name="hr_information.initials" id="hr_initials" :label="trans('admin/users/general.initials')">
        <x-slot:input>
            <input class="form-control" id="hr_initials" name="hr_information[initials]"
                maxlength="{{ \App\Models\User::HR_TEXT_FIELDS['initials'] }}"
                value="{{ old('hr_information.initials', $hr['initials'] ?? '') }}">
        </x-slot:input>
    </x-form.row>

    <x-form.row name="first_name" :item="$user" :label="trans('admin/users/general.full_names')" required />
    <x-form.row name="last_name" :item="$user" :label="trans('admin/users/general.surname')" />
    <x-form.row name="employee_num" :item="$user" :label="trans('admin/users/general.persal_employee_number')" />
    <x-form.row name="jobtitle" :item="$user" :label="trans('admin/users/table.job_title_description')" />
    <x-form.row name="mobile" :item="$user" :label="trans('admin/users/general.cellphone')"
        type="tel" input_icon="mobile" input_group_addon="left" />

    @foreach (\Illuminate\Support\Arr::except(\App\Models\User::HR_TEXT_FIELDS, ['initials']) as $field => $limit)
        @if ($field === 'cluster_name')
            <h4>{{ trans('admin/users/general.hr_organisation') }}</h4>
        @endif
        <x-form.row :name="'hr_information.'.$field" :id="'hr_'.$field" :label="trans('admin/users/general.'.$field)">
            <x-slot:input>
                <input class="form-control" id="hr_{{ $field }}" name="hr_information[{{ $field }}]" maxlength="{{ $limit }}"
                    value="{{ old('hr_information.'.$field, $hr[$field] ?? '') }}">
            </x-slot:input>
        </x-form.row>
    @endforeach

    <h4>{{ trans('admin/users/general.hr_employment_dates') }}</h4>
    @foreach (\App\Models\User::HR_DATE_FIELDS as $field)
        <x-form.row :name="'hr_information.'.$field" :id="'hr_'.$field" :label="trans('admin/users/general.'.$field)">
            <x-slot:input>
                <input class="form-control" type="date" id="hr_{{ $field }}" name="hr_information[{{ $field }}]"
                    value="{{ old('hr_information.'.$field, $hr[$field] ?? '') }}">
            </x-slot:input>
        </x-form.row>
    @endforeach

    <x-form.row name="start_date" :item="$user" :label="trans('general.start_date')" type="datepicker" />
    <x-form.row name="end_date" :item="$user" :label="trans('general.end_date')" type="datepicker" />
</fieldset>
