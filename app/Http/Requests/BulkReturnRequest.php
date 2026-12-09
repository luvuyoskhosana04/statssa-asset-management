<?php

namespace App\Http\Requests;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\License;
use Illuminate\Validation\Rule;

class BulkReturnRequest extends Request
{
    public function authorize(): bool
    {
        return $this->user()->can('checkin', Asset::class)
            || $this->user()->can('checkin', Accessory::class)
            || $this->user()->can('checkin', License::class);
    }

    public function rules(): array
    {
        if ($this->routeIs('hardware.bulkreturn.scan')) {
            return ['tag' => ['required', 'string', 'max:255']];
        }
        if ($this->routeIs('hardware.bulkreturn.person')) {
            return ['identifier' => ['required', 'string', 'max:255']];
        }

        return [
            'idempotency_key' => ['required', 'uuid'],
            'office_id' => ['required', 'integer', 'min:1'],
            'items' => ['required', 'array', 'list', 'min:1', 'max:200'],
            'items.*.type' => ['required', Rule::in(['asset', 'accessory', 'license', 'project_accessory'])],
            'items.*.id' => ['required', 'integer', 'min:1'],
            'items.*.user_id' => ['required', 'integer', 'min:1'],
            'items.*.token' => ['required', 'string', 'size:64'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.status_id' => ['nullable', 'integer', 'min:1'],
            'items.*.condition' => ['nullable', Rule::in(['good', 'fair', 'damaged', 'faulty', 'missing_parts'])],
            'items.*.room_id' => ['nullable', 'integer', 'min:1'],
            'items.*.note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
