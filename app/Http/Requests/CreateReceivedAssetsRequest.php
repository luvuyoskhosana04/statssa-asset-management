<?php

namespace App\Http\Requests;

use App\Models\Asset;
use Illuminate\Validation\Rule;

class CreateReceivedAssetsRequest extends Request
{
    public const CONDITIONS = ['very_good', 'good', 'fair', 'poor'];

    public static function supportedConditions(): array
    {
        // Earlier Scan to Receive drafts may still contain the original condition codes.
        return array_unique([...self::CONDITIONS, ...ReceiveAssetRequest::CONDITIONS]);
    }

    public function authorize(): bool
    {
        return $this->user()->can('receive', Asset::class) && $this->user()->can('view', Asset::class);
    }

    public function rules(): array
    {
        return [
            'request_key' => ['required', 'uuid'],
            'intake_mode' => ['nullable', 'in:two_scan'],
            'derive_order_details' => ['nullable', 'boolean'],
            'items.*.serial' => ['required_if:intake_mode,two_scan', 'nullable', 'string', 'max:255', 'distinct:ignore_case', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'model_id' => ['nullable', 'integer', Rule::exists('models', 'id')->whereNull('deleted_at')],
            'status_id' => ['required', 'integer', Rule::exists('status_labels', 'id')->whereNull('deleted_at')->where('archived', 0)],
            'company_id' => ['nullable', 'integer', Rule::exists('companies', 'id')->whereNull('deleted_at')],
            'location_id' => ['nullable', 'integer', Rule::exists('locations', 'id')->whereNull('deleted_at')],
            'order_number' => ['nullable', 'string', 'max:191'],
            'condition' => ['nullable', Rule::in(['not_recorded', ...self::supportedConditions()])],
            'note' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'list', 'min:1', 'max:200'],
            'items.*.asset_tag' => ['required', 'string', 'max:255', 'distinct:ignore_case', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'items.*.model_id' => ['nullable', 'integer', Rule::exists('models', 'id')->whereNull('deleted_at')],
            'items.*.note' => ['nullable', 'string', 'max:5000'],
        ] + self::orderRules() + self::deliveryRules('items.*.delivery', true);
    }

    public static function orderRules(): array
    {
        return [
            'expected' => ['nullable', 'integer', 'min:1', 'max:200'],
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')->whereNull('deleted_at')],
            'purchase_date' => ['nullable', 'date_format:Y-m-d'],
            'unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999999999999.99', 'decimal:0,2'],
        ];
    }

    public static function deliveryRules(string $path, bool $requireCustodian = false): array
    {
        return [
            $path => ['nullable', 'array:invoice_number,delivery_date,warranty_start,warranty_end,custodian,condition,confirmed,destination,personnel_number,department,responsible_employee_number'],
            $path.'.invoice_number' => ['nullable', 'string', 'max:191'],
            $path.'.delivery_date' => ['nullable', 'date_format:Y-m-d'],
            $path.'.warranty_start' => ['nullable', 'date_format:Y-m-d'],
            $path.'.warranty_end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$path.'.warranty_start'],
            $path.'.custodian' => [
                ...($requireCustodian ? ['required_if:'.$path.'.destination,end_user'] : []),
                'nullable', 'string', 'max:191',
            ],
            $path.'.destination' => ['nullable', 'in:location,end_user'],
            $path.'.personnel_number' => ['nullable', 'string', 'max:191'],
            $path.'.department' => ['nullable', 'string', 'max:191'],
            $path.'.responsible_employee_number' => ['nullable', 'string', 'max:191'],
            $path.'.condition' => ['nullable', Rule::in(self::supportedConditions())],
            $path.'.confirmed' => ['nullable', 'boolean'],
        ];
    }
}
