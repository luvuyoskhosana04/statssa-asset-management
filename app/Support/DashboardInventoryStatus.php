<?php

namespace App\Support;

use App\Models\Asset;
use Illuminate\Database\Eloquent\Builder;

final class DashboardInventoryStatus
{
    public const BUCKETS = ['deployed', 'ready', 'out', 'other'];

    public static function projectReservationExpression(): string
    {
        return "(LOWER(TRIM(chart_status.name)) LIKE '%reserved%project%' OR EXISTS (SELECT 1 FROM project_asset WHERE project_asset.asset_id = assets.id))";
    }

    // Keep this classification shared between chart aggregation and asset-list drill-downs.
    public static function expression(): string
    {
        $name = 'LOWER(TRIM(chart_status.name))';

        $reserved = self::projectReservationExpression();

        return "CASE
            WHEN $name = 'awaiting receipt' THEN 'receipt'
            WHEN $name = 'in transit' THEN 'transit'
            WHEN $name IN ('lost or stolen', 'lost', 'stolen') THEN 'lost'
            WHEN $name IN ('awaiting inspection', 'on hold', 'unavailable - damaged', 'damaged', 'out of service', 'being repaired', 'broken')
                THEN 'out'
            WHEN $reserved THEN CASE WHEN assets.assigned_to > 0 THEN 'deployed' ELSE 'other' END
            WHEN chart_status.deployable = 0 AND chart_status.pending = 0 THEN 'out'
            WHEN assets.assigned_to > 0 AND chart_status.pending = 0 THEN 'deployed'
            WHEN assets.assigned_to IS NULL AND chart_status.deployable = 1 AND chart_status.pending = 0 THEN 'ready'
            ELSE 'other' END";
    }

    public static function filter(Builder $assets, string $bucket): void
    {
        if (! in_array($bucket, [...self::BUCKETS, 'receipt', 'transit', 'lost', 'received'], true)) {
            return;
        }

        $matching = DashboardAssetFilters::withStatus(Asset::notArchived())
            ->select('assets.id')->whereRaw(self::expression().($bucket === 'received' ? ' <> ?' : ' = ?'), [
                $bucket === 'received' ? 'receipt' : $bucket,
            ]);
        $assets->whereIn('assets.id', $matching);
    }
}
