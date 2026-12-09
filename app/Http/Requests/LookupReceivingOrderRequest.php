<?php

namespace App\Http\Requests;

use App\Models\Asset;

class LookupReceivingOrderRequest extends Request
{
    protected $rules = [
        'order_number' => 'required|string|max:191',
        'company_id' => 'nullable|integer',
    ];

    public function authorize(): bool
    {
        return $this->user()->can('receive', Asset::class) && $this->user()->can('view', Asset::class);
    }
}
