<?php

namespace App\Support;

use App\Models\Asset;
use App\Models\Setting;
use Illuminate\Support\Collection;

class ReceivingOrderDetails
{
    public static function forNumber(string $number, ?int $companyId): array
    {
        if ($number === '') {
            return [];
        }

        return Asset::where('order_number', $number)
            ->when($companyId, fn ($query) => $query->where('company_id', $companyId))
            ->with([
                'model.category', 'supplier',
                'orderItems' => fn ($query) => $query->where('qty', '>', 0)->whereHas('order', fn ($order) => $order->where('order_number', $number))
                    ->with('order.supplier')->orderByDesc('id'),
            ])->get()
            ->filter(fn (Asset $asset) => $asset->model?->category?->category_type === 'asset')
            ->groupBy('model_id')->map(function (Collection $assets) {
                $model = $assets->first()->model;
                $lines = $assets->map(function (Asset $asset) {
                    $line = $asset->orderItems->first();
                    $order = $line?->order;
                    $supplier = $order?->supplier ?? $asset->supplier;
                    $price = $line?->price ?? $asset->purchase_cost;

                    return [
                        'quantity' => $line?->qty ?? 1,
                        'supplier_id' => $supplier?->id,
                        'supplier_name' => $supplier?->name,
                        'purchase_date' => ($order?->purchase_date ?? $asset->purchase_date)?->toDateString(),
                        'unit_price' => $price === null ? null : number_format((float) $price, 2, '.', ''),
                        'currency' => $order?->displayCurrency() ?? Setting::getSettings()?->default_currency,
                    ];
                });

                return [
                    'model_id' => $model->id,
                    'label' => $model->name.($model->model_number ? ' · '.$model->model_number : ''),
                    'expected' => $lines->sum('quantity'),
                    'supplier_id' => self::sharedValue($lines, 'supplier_id'),
                    'supplier_name' => self::sharedValue($lines, 'supplier_name'),
                    'purchase_date' => self::sharedValue($lines, 'purchase_date'),
                    'unit_price' => $lines->pluck('currency')->unique()->count() === 1 ? self::sharedValue($lines, 'unit_price') : null,
                    'currency' => self::sharedValue($lines, 'currency'),
                ];
            })->values()->all();
    }

    private static function sharedValue(Collection $lines, string $field): mixed
    {
        $values = $lines->pluck($field)->unique();

        return $values->count() === 1 ? $values->first() : null;
    }
}
