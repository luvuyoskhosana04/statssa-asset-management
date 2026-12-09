<?php

namespace App\Http\Requests;

use App\Models\Asset;

class ReceiptHistoryRequest extends Request
{
    protected $rules = [
        'q' => 'nullable|string|max:200',
        'page' => 'nullable|integer|min:1',
        'per_page' => 'nullable|integer|min:1',
        'from' => 'nullable|date_format:Y-m-d',
        'to' => 'nullable|date_format:Y-m-d',
        'location' => 'nullable|string|max:255',
        'sample' => 'nullable|boolean',
        'receipt' => 'nullable|string|max:40',
    ];

    public function authorize(): bool
    {
        return $this->user()->can('update', Asset::class) || ($this->user()->can('receive', Asset::class) && $this->user()->can('view', Asset::class));
    }
}
