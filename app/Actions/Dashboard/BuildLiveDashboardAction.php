<?php

namespace App\Actions\Dashboard;

use App\Helpers\Helper;
use App\Models\Asset;
use App\Models\Location;
use App\Models\Setting;
use App\Models\User;
use App\Support\CheckoutAcknowledgements;
use App\Support\DashboardAssetFilters;
use App\Support\DashboardAttention;
use App\Support\DashboardInventoryStatus;
use App\Support\DashboardLocationProvinces;
use App\Support\LowStock;
use App\Support\OfficeFilter;
use Illuminate\Support\Facades\Cache;

class BuildLiveDashboardAction
{
    public static function run(string $tab): array
    {
        $now = now();
        $today = $now->toDateString();
        $currencies = [];
        $preferredCurrency = Setting::getSettings()?->default_currency ?: 'ZAR';
        $totals = array_fill_keys(DashboardInventoryStatus::BUCKETS, 0);
        $deployedForGauge = 0;
        $counts = array_fill_keys(['overdue', 'due', 'receipt', 'transit'], 0);
        $risks = array_fill_keys(['out', 'overdue', 'receipt', 'lost'], ['count' => 0, 'values' => []]);
        $attentionValues = array_fill_keys(['out', 'overdue', 'receipt'], ['count' => 0, 'values' => []]);
        $categories = $locations = $timeline = [];
        $past = $undated = 0;
        $emptyGroup = ['name' => '', 'counts' => $totals];
        $emptyPeriod = ['count' => 0, 'values' => []];
        $locationGroups = DashboardLocationProvinces::resolve(Location::query()->get(['id', 'parent_id', 'state']));
        $source = DashboardAssetFilters::withCategory(DashboardAssetFilters::withStatus(
            DashboardAssetFilters::valuedAssets(OfficeFilter::apply(Asset::notArchived(), 'assets.location_id'))
        ))->select([
            'assets.id', 'assets.location_id', 'assets.asset_eol_date', 'assets.expected_checkin',
            'assets.assigned_to', 'chart_category.id as category_id', 'chart_category.name as category_name',
        ])->selectRaw(DashboardInventoryStatus::expression().' AS inventory_bucket')
            ->selectRaw(DashboardAssetFilters::AMOUNT.' AS recorded_value')
            ->selectRaw(DashboardAssetFilters::CURRENCY.' AS recorded_currency', DashboardAssetFilters::currencyBindings());
        if ($tab === 'overview') {
            $source->addSelect('assets.assigned_type')
                ->selectRaw('CASE WHEN '.DashboardInventoryStatus::projectReservationExpression().' THEN 1 ELSE 0 END AS project_reserved');
        }
        $warrantyMonths = request()->query('dashboard_warranty_months') === '12' ? '12' : '6';
        $warrantyStart = $now->copy()->startOfDay();
        $warrantyEnd = DashboardAttention::warrantyWindowEnd($warrantyStart, $warrantyMonths);
        $warrantyWarning = $warrantyStart->copy()->addDays(90);
        $warranties = [];
        if ($tab === 'lifecycle') {
            $source->addSelect(['assets.purchase_date', 'assets.warranty_months']);
            for ($month = $warrantyStart->copy()->startOfMonth(); $month->lt($warrantyEnd); $month->addMonth()) {
                $warranties[$month->format('Y-m')] = [$month->translatedFormat('M Y'), 0, 0];
            }
        }
        $periodEnd = DashboardAttention::end($now)->toDateTimeString();
        $asOf = $now->toDateTimeString();
        $monthlyTimeline = request()->query('period') === 'monthly';
        $periodStart = $monthlyTimeline ? $now->copy()->startOfMonth() : $now->copy()->startOfYear();
        $periods = ['past' => [trans('dashboard_reference.eol_legend.0'), 'rf-out']];
        for ($i = 0; $i < ($monthlyTimeline ? 6 : 5); $i++) {
            $start = $monthlyTimeline ? $periodStart->copy()->addMonths($i) : $periodStart->copy()->addYears($i);
            $key = $start->format($monthlyTimeline ? 'Y-m' : 'Y');
            $periods[$key] = [$start->translatedFormat($monthlyTimeline ? 'M Y' : 'Y'), 'rf-ready'];
        }
        $periods['later'] = [trans('dashboard_reference.timeline_later'), 'rf-ready'];

        foreach ($source->lazyById(500, 'assets.id', 'id') as $asset) {
            if ($warranties && $asset->warranty_months > 0 && ($expiry = $asset->warranty_expires)
                && $expiry->gte($warrantyStart) && $expiry->lt($warrantyEnd)) {
                $warranties[$expiry->format('Y-m')][$expiry->lte($warrantyWarning) ? 1 : 2]++;
            }
            $bucket = $asset->inventory_bucket;
            if ($tab === 'overview' && (
                ($bucket === 'deployed' && in_array($asset->assigned_type, [Location::class, User::class], true))
                || ($asset->project_reserved && in_array($bucket, ['deployed', 'other'], true))
            )) {
                $deployedForGauge++;
            }
            $expected = $asset->getRawOriginal('expected_checkin');
            $isOverdue = $asset->assigned_to > 0 && $expected && $expected < $asOf;
            if ($isOverdue) {
                $counts['overdue']++;
                self::addValue($attentionValues['overdue'], $asset);
            } elseif ($asset->assigned_to > 0 && $expected && $expected < $periodEnd) {
                $counts['due']++;
            }
            if ($bucket === 'receipt' || $bucket === 'transit') {
                $counts[$bucket]++;
            }

            if ($bucket === 'receipt' || $bucket === 'out') {
                self::addValue($attentionValues[$bucket], $asset);
            }

            if ($asset->recorded_value !== null) {
                $currencies[$asset->recorded_currency] = true;
            }
            $risk = match ($bucket) {
                'lost', 'receipt', 'out' => $bucket,
                default => $isOverdue ? 'overdue' : null,
            };
            if ($risk !== null) {
                self::addValue($risks[$risk], $asset);
            }

            if ($bucket === 'receipt') {
                continue;
            }
            $group = isset($totals[$bucket]) ? $bucket : 'other';
            $totals[$group]++;
            $category = $asset->category_id ?? 'none';
            $categories[$category] ??= ['name' => $asset->category_name ?? trans('presentation.chart_unspecified')] + $emptyGroup;
            $categories[$category]['counts'][$group]++;
            $location = $locationGroups[$asset->location_id] ?? ['key' => DashboardLocationProvinces::UNSPECIFIED, 'label' => trans('presentation.chart_province_unspecified')];
            $locations[$location['key']] ??= ['name' => $location['label']] + $emptyGroup;
            $locations[$location['key']]['counts'][$group]++;

            $date = $asset->getRawOriginal('asset_eol_date');
            if (! $date || $date === '0000-00-00') {
                $undated++;

                continue;
            }
            if ($date < $today) {
                $past++;
                $period = 'past';
            } else {
                $key = substr($date, 0, $monthlyTimeline ? 7 : 4);
                $period = isset($periods[$key]) ? $key : 'later';
            }
            $timeline[$period] ??= $emptyPeriod;
            self::addValue($timeline[$period], $asset);
        }

        $currency = request()->query('currency');
        if (! is_string($currency) || ! isset($currencies[$currency])) {
            $currency = isset($currencies[$preferredCurrency]) || ! $currencies ? $preferredCurrency : array_key_first($currencies);
        }
        $timeline = array_replace(array_fill_keys(array_keys($periods), $emptyPeriod), $timeline);
        $stock = $acknowledgements = [];
        $previousAttention = null;
        if ($tab === 'overview') {
            $stock = array_values(array_filter(LowStock::visibleRows(belowMinimum: true), fn ($row) => $row['type'] !== 'licenses'));
            usort($stock, fn ($a, $b) => $a['remaining'] / max(1, $a['min_amt']) <=> $b['remaining'] / max(1, $b['min_amt'])
                ?: strnatcasecmp($a['name'], $b['name']));
            if (CheckoutAcknowledgements::canView()) {
                $acknowledgements = [
                    'pending' => CheckoutAcknowledgements::pending()->count(),
                    'overdue' => CheckoutAcknowledgements::pending(overdueOnly: true)->count(),
                    'has_deadline' => CheckoutAcknowledgements::deadlineDays() !== null,
                ];
            }
            $user = request()->user();
            $scope = hash('sha256', serialize([
                $user->getAuthIdentifier(),
                $user->company_id,
                $user->permissions,
                $user->groups->sortBy('id')->pluck('permissions', 'id')->all(),
                Setting::getSettings()?->full_multiple_companies_support,
                collect(OfficeFilter::ids(request()))->sort()->values()->all(),
            ]));
            $snapshotKey = 'dashboard-attention-weekly:v1:'.$scope.':';
            $previousAttention = Cache::get($snapshotKey.$now->copy()->subWeek()->toDateString());
            Cache::add($snapshotKey.$today, [
                $counts['overdue'], $acknowledgements['pending'] ?? null, $counts['receipt'],
                $counts['transit'], $totals['out'], LowStock::canView() ? count($stock) : null,
            ], $now->copy()->addDays(15));
        }

        return [
            'now' => $now, 'office' => OfficeFilter::selected(request())?->name,
            'categories' => $categories, 'locations' => $locations, 'totals' => $totals, 'counts' => $counts,
            'deployed_for_gauge' => $deployedForGauge,
            'risks' => $risks, 'attention_values' => $attentionValues, 'timeline' => $timeline, 'periods' => $periods, 'past' => $past, 'undated' => $undated,
            'currency' => $currency, 'currency_label' => Helper::currencyDisplayLabel($currency), 'currencies' => array_keys($currencies),
            'stock' => LowStock::withLocations(array_slice($stock, 0, 6)), 'stock_total' => count($stock), 'acknowledgements' => $acknowledgements,
            'previous_attention' => $previousAttention,
            'warranties' => array_values($warranties), 'warranty_months' => $warrantyMonths,
        ];
    }

    private static function addValue(array &$group, Asset $asset): void
    {
        $group['count']++;
        if ($asset->recorded_value !== null) {
            $currency = $asset->recorded_currency;
            $group['values'][$currency] = ($group['values'][$currency] ?? 0) + (float) $asset->recorded_value;
        }
    }
}
