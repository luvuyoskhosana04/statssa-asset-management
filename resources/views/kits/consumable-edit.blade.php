@extends('layouts/edit-form', [
    'requiredOnly' => true,
    'createText' => trans('admin/kits/general.append_consumable'),
    'updateText' => trans('admin/kits/general.update_appended_consumable'),
    'formAction' => route('kits.consumables.update', ['kit' => $kit->id, 'consumable_id' => $item->consumable_id]),
])

{{-- Page content --}}
@section('inputFields')
@include ('partials.forms.edit.consumable-select', ['translated_name' => trans('general.consumable'), 'fieldname' => 'consumable_id', 'required' => 'true'])

<div class="form-group {{ $errors->has('quantity') ? ' has-error' : '' }}">
    <label for="quantity" class="col-md-3 control-label">{{ trans('general.quantity') }}</label>
    <div class="col-md-7 required">
        <div class="col-md-2" style="padding-left:0px">
            <input class="form-control" type="text" name="quantity" id="quantity" value="{{ old('quantity', $item->quantity) }}" />
        </div>
        <x-form.error name="quantity" />
    </div>
</div>

<input type="hidden" name="pivot_id" value="{{$item->id}}">
{{-- <input class="form-control" type="text" name="quantity" id="quantity" value="{{ old('quantity', $item->quantity) }}" /> --}}

@stop
