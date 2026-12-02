<?php

namespace App\Support;

use App\Models\Asset;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class DashboardAttention
{
    public static function end(Carbon $start): Carbon
    {
        return $start->copy()->addDays(14);
    }

    public static function assets(Builder $query, string $status, Carbon $start): Builder
    {
        $query->notArchived();

        if ($status === 'ExpiringWarranties') {
            return $query->whereIntegerInRaw('assets.id', self::expiringWarrantyIds($start));
        }

        $query->where('assets.assigned_to', '>', 0);

        return $status === 'ReturnsOverdue'
            ? $query->where('assets.expected_checkin', '<', $start)
            : $query->where('assets.expected_checkin', '>=', $start)->where('assets.expected_checkin', '<', self::end($start));
    }

    public static function people(Builder $query, Carbon $start): Builder
    {
        return $query->withoutTrashed()
            ->where('users.end_date', '>=', $start->toDateString())
            ->where('users.end_date', '<', self::end($start)->toDateString());
    }

    private static function expiringWarrantyIds(Carbon $start): array
    {
        $end = self::end($start);
        $assets = Asset::notArchived()->whereNotNull('purchase_date')->where('warranty_months', '>', 0)
            ->select(['id', 'purchase_date', 'warranty_months']);

        return $assets->cursor()
            ->filter(fn (Asset $asset) => $asset->warranty_expires?->gte($start) && $asset->warranty_expires->lt($end))
            ->pluck('id')->all();
    }
}
