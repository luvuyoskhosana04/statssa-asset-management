<?php

namespace App\Actions\Dashboard;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\License;
use App\Models\Location;
use App\Models\User;
use App\Support\CheckoutAcknowledgements;
use App\Support\DashboardAssetFilters;
use App\Support\DashboardAttention;
use App\Support\DashboardLocationProvinces;
use App\Support\LowStock;
use App\Support\OfficeFilter;
use Illuminate\Support\Facades\Gate;

class BuildDashboardInsightsAction
{
    public static function run(): array
    {
        $start = today();
        $end = DashboardAttention::end($start);
        $acknowledgements = CheckoutAcknowledgements::pending(overdueOnly: true);
        $oldestAcknowledgement = $acknowledgements->last();
        $data = [
            'start' => $start->toDateString(),
            'end' => $end->copy()->subDay()->toDateString(),
            'assets' => null,
            'offboarding' => null,
            'pending_offboarding' => null,
            'low_stock' => count(LowStock::visibleRows(belowMinimum: true)),
            'overdue_acknowledgements' => $acknowledgements->count(),
            'oldest_acknowledgement_deadline' => $oldestAcknowledgement?->created_at->copy()
                ->addDays(CheckoutAcknowledgements::deadlineDays())->toDateString(),
        ];
        if (Gate::allows('view', User::class)) {
            $offboarding = DashboardAttention::people(OfficeFilter::apply(User::query(), 'users.location_id'), $start)
                ->selectRaw('COUNT(*) AS total, MIN(users.end_date) AS next_end_date')->first();
            $data['offboarding'] = (int) $offboarding->total;
            $data['next_offboarding_date'] = $offboarding->next_end_date;
            $data['pending_offboarding'] = self::pendingOffboarding();
        }
        if (! Gate::allows('view', Asset::class)) {
            return $data;
        }

        $officeAssets = OfficeFilter::apply(Asset::query(), 'assets.location_id');
        $active = (clone $officeAssets)->notArchived();
        $due = DashboardAttention::assets(clone $officeAssets, 'ReturnsDue', $start);
        $overdue = DashboardAttention::assets(clone $officeAssets, 'ReturnsOverdue', $start);
        $warranties = DashboardAttention::assets(clone $officeAssets, 'ExpiringWarranties', $start);
        $total = (clone $active)->count();
        $deployed = (clone $active)->where('assigned_to', '>', 0)->count();
        [$statusExpression, $statusBindings] = DashboardAssetFilters::statusExpression();
        $statuses = DashboardAssetFilters::withStatus(clone $active)
            ->selectRaw($statusExpression.' AS label, COUNT(*) AS count', $statusBindings)
            ->groupBy('label')->orderByDesc('count')->get()->map(fn ($row) => ['label' => $row->label, 'count' => (int) $row->count])->all();

        $byCategory = DashboardAssetFilters::withCategory(clone $active)
            ->selectRaw('chart_category.id AS group_id, chart_category.name AS label, COUNT(*) AS count, SUM(CASE WHEN assets.assigned_to IS NULL AND NOT EXISTS (SELECT 1 FROM project_asset WHERE project_asset.asset_id = assets.id) AND assets.status_id IN (SELECT id FROM status_labels WHERE deployable = 1 AND pending = 0 AND archived = 0 AND deleted_at IS NULL) THEN 1 ELSE 0 END) AS available')
            ->groupBy('chart_category.id', 'chart_category.name')->orderByDesc('count')->get()
            ->map(fn ($row) => ['id' => $row->group_id, 'label' => $row->label ?? trans('presentation.chart_unspecified'), 'count' => (int) $row->count, 'available' => (int) $row->available])->all();
        $officeDetails = Location::query()->select(['locations.id', 'locations.name', 'locations.city', 'locations.state', 'locations.country', 'locations.parent_id', 'locations.location_kind']);
        $officeCounts = (clone $active)->selectRaw('assets.location_id, COUNT(*) AS count')->groupBy('assets.location_id');
        $officeRows = $officeDetails->leftJoinSub($officeCounts, 'chart_count', 'chart_count.location_id', '=', 'locations.id')
            ->selectRaw('COALESCE(chart_count.count, 0) AS count');
        $officeRows = $officeRows->orderByDesc('count')->get();
        $provinces = DashboardLocationProvinces::resolve($officeRows);
        if (! Gate::allows('view', Location::class)) {
            $officeRows = $officeRows->filter(fn ($row) => $row->count > 0);
        }
        $locations = $officeRows->map(fn ($row) => [
            'id' => $row->id, 'label' => $row->name, 'city' => $row->city, 'province' => $row->state,
            'province_group' => $provinces[$row->id] ?? null,
            'country' => $row->country, 'parent_id' => $row->parent_id, 'kind' => $row->location_kind, 'count' => (int) $row->count,
        ])->values()->all();
        $unlocated = $total - array_sum(array_column($locations, 'count'));
        if ($unlocated > 0) {
            $locations[] = ['id' => null, 'label' => trans('presentation.chart_unspecified'), 'city' => null, 'province' => null, 'country' => null, 'count' => $unlocated];
        }

        $expiringWarranties = (clone $warranties)->get(['assets.id', 'assets.purchase_date', 'assets.warranty_months']);
        $data['assets'] = [
            'due' => $due->count(), 'overdue' => $overdue->count(), 'warranties' => $expiringWarranties->count(),
            'next_warranty_expiry' => $expiringWarranties->min('warranty_expires')?->toDateString(),
            'due_value' => self::assetValues($due),
            'warranty_value' => self::assetValues($warranties),
            'total' => $total, 'archived' => (clone $officeAssets)->archived()->count(), 'deployed' => $deployed, 'statuses' => $statuses,
            'categories' => $byCategory, 'locations' => $locations,
            'costs' => self::purchaseCosts(),
        ];

        return $data;
    }

    private static function pendingOffboarding(): array
    {
        $relations = [];
        if (Gate::allows('view', Asset::class)) {
            $relations['assets as outstanding_assets'] = fn ($query) => $query->notArchived()->whereNull('assets.deleted_at');
        }
        if (Gate::allows('view', Accessory::class)) {
            $relations['accessories as outstanding_accessories'] = fn ($query) => $query->whereNull('accessories.deleted_at');
        }
        if (Gate::allows('view', License::class)) {
            $relations['directLicenses as outstanding_licenses'] = fn ($query) => $query->whereNull('licenses.deleted_at');
        }
        $people = OfficeFilter::apply(User::withTrashed(), 'users.location_id')->select(['users.id', 'first_name', 'last_name', 'display_name', 'end_date'])->where(function ($query) {
            $query->where('end_date', '<=', today())->orWhere('activated', false)->orWhereNotNull('users.deleted_at');
        })->withCount($relations)->get()->filter(function ($user) {
            return ($user->outstanding_assets ?? 0) + ($user->outstanding_accessories ?? 0) + ($user->outstanding_licenses ?? 0) > 0;
        });
        $value = Gate::allows('view', Asset::class)
            ? self::assetValues(Asset::notArchived()->where('assigned_type', User::class)->whereIn('assigned_to', $people->pluck('id')))
            : null;

        return [
            'count' => $people->count(),
            'assets' => Gate::allows('view', Asset::class) ? $people->sum('outstanding_assets') : null,
            'accessories' => Gate::allows('view', Accessory::class) ? $people->sum('outstanding_accessories') : null,
            'licenses' => Gate::allows('view', License::class) ? $people->sum('outstanding_licenses') : null,
            'asset_value' => $value,
            'people' => $people->map(fn ($user) => [
                'id' => $user->id, 'name' => $user->full_name,
                'end_date' => $user->getRawOriginal('end_date'),
                'assets' => $user->outstanding_assets,
                'accessories' => $user->outstanding_accessories,
                'licenses' => $user->outstanding_licenses,
            ])->values()->all(),
        ];
    }

    private static function assetValues($query): array
    {
        $count = (clone $query)->count();
        $totals = self::valueTotals(DashboardAssetFilters::valuedAssets($query));

        return ['totals' => $totals, 'unpriced' => $count - array_sum(array_column($totals, 'priced'))];
    }

    private static function valueTotals($query): array
    {
        $currency = DashboardAssetFilters::CURRENCY;
        $bindings = DashboardAssetFilters::currencyBindings();

        return $query->whereRaw(DashboardAssetFilters::AMOUNT.' IS NOT NULL')
            ->selectRaw($currency.' AS currency, SUM('.DashboardAssetFilters::AMOUNT.') AS amount, COUNT(*) AS priced', $bindings)
            ->groupBy('currency')->orderBy('currency')->get()->map(fn ($row) => ['currency' => $row->currency, 'amount' => (float) $row->amount, 'priced' => (int) $row->priced])->all();
    }

    private static function purchaseCosts(): array
    {
        $query = DashboardAssetFilters::valuedAssets(OfficeFilter::apply(Asset::notArchived(), 'assets.location_id'));
        $currency = DashboardAssetFilters::CURRENCY;
        $bindings = DashboardAssetFilters::currencyBindings();
        $amount = DashboardAssetFilters::AMOUNT;
        $totals = self::valueTotals(clone $query);
        $groups = DashboardAssetFilters::VALUE_GROUPS;
        if (Gate::allows('view', User::class)) {
            DashboardAssetFilters::joinDepartment($query);
        } else {
            unset($groups['department']);
        }
        $purchaseDate = 'COALESCE(chart_order.purchase_date, assets.purchase_date)';
        $period = "CASE WHEN YEAR($purchaseDate) > 0 AND MONTH($purchaseDate) BETWEEN 1 AND 12 THEN DATE_FORMAT($purchaseDate, '%Y-%m-01') ELSE NULL END";
        $timeline = (clone $query)->whereRaw($amount.' IS NOT NULL')
            ->selectRaw($currency.' AS currency, '.$period.' AS period, SUM('.$amount.') AS amount, COUNT(*) AS priced', $bindings)
            ->groupBy('currency', 'period')->orderBy('period')->get()
            ->map(fn ($row) => ['currency' => $row->currency, 'period' => $row->period, 'amount' => (float) $row->amount, 'priced' => (int) $row->priced])->all();
        $result = ['totals' => $totals, 'timeline' => $timeline];
        foreach ($groups as $key => [$id, $label]) {
            $result[$key] = (clone $query)->whereRaw($amount.' IS NOT NULL')
                ->selectRaw($currency.' AS currency, '.$label.' AS label, '.$id.' AS group_id, SUM('.$amount.') AS amount', $bindings)
                ->groupBy('currency', $id, $label)->orderByDesc('amount')->get()
                ->map(fn ($row) => ['currency' => $row->currency, 'id' => $row->group_id, 'label' => $row->label ?? trans('presentation.chart_unspecified'), 'amount' => (float) $row->amount])->all();
        }

        return $result;
    }
}
