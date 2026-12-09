<?php

namespace App\Support;

use App\Models\Asset;
use App\Models\Location;
use App\Models\OrderItem;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DashboardAssetFilters
{
    public const AMOUNT = 'COALESCE(chart_line.price, assets.purchase_cost)';

    public const CURRENCY = 'COALESCE(NULLIF(chart_order.currency, ?), NULLIF(cost_location.currency, ?), ?)';

    public const VALUE_GROUPS = [
        'location' => ['cost_location.id', 'cost_location.name'],
        'manufacturer' => ['cost_maker.id', 'cost_maker.name'],
        'department' => ['cost_department.id', 'cost_department.name'],
    ];

    public static function currencyBindings(): array
    {
        return ['', '', Setting::getSettings()->default_currency ?: trans('presentation.chart_currency_unspecified')];
    }

    public static function valuedAssets(Builder $query): Builder
    {
        // The latest qualifying order line supplies the recorded value, with the asset cost as fallback.
        $lastPurchase = OrderItem::where('item_type', Asset::class)->where('qty', '>', 0)
            ->whereHas('order')->selectRaw('item_id, MAX(id) AS line_id')->groupBy('item_id');

        return $query->leftJoinSub($lastPurchase, 'chart_purchase', 'chart_purchase.item_id', '=', 'assets.id')
            ->leftJoin('order_items as chart_line', 'chart_line.id', '=', 'chart_purchase.line_id')
            ->leftJoin('orders as chart_order', 'chart_order.id', '=', 'chart_line.order_id')
            ->leftJoin('locations as cost_location', 'cost_location.id', '=', 'assets.location_id')
            ->leftJoin('models as cost_model', 'cost_model.id', '=', 'assets.model_id')
            ->leftJoin('manufacturers as cost_maker', 'cost_maker.id', '=', 'cost_model.manufacturer_id');
    }

    public static function joinDepartment(Builder $query): Builder
    {
        return $query->leftJoin('users as cost_user', function ($join) {
            $join->on('cost_user.id', '=', 'assets.assigned_to')->where('assets.assigned_type', '=', User::class);
        })->leftJoin('departments as cost_department', 'cost_department.id', '=', 'cost_user.department_id');
    }

    public static function withStatus(Builder $query): Builder
    {
        return $query->leftJoin('status_labels as chart_status', 'chart_status.id', '=', 'assets.status_id');
    }

    public static function statusExpression(): array
    {
        $label = 'COALESCE(chart_status.name, ?)';
        $bindings = [trans('presentation.chart_unspecified')];
        if (Setting::getSettings()->dash_chart_type !== 'name') {
            $label = 'CASE WHEN chart_status.pending = 1 THEN ? WHEN chart_status.deployable = 1 THEN ? ELSE ? END';
            $bindings = [trans('general.pending'), trans('general.ready_to_deploy'), trans('general.undeployable')];
        }

        return [
            'CASE WHEN assets.assigned_to > 0 THEN ? WHEN EXISTS (SELECT 1 FROM project_asset WHERE project_asset.asset_id = assets.id) THEN ? ELSE '.$label.' END',
            array_merge([trans('general.deployed'), trans('projects.reserved_stock')], $bindings),
        ];
    }

    public static function withCategory(Builder $query): Builder
    {
        return $query->leftJoin('models as chart_model', 'chart_model.id', '=', 'assets.model_id')
            ->leftJoin('categories as chart_category', 'chart_category.id', '=', 'chart_model.category_id');
    }

    public static function apply(Builder $assets, Request $request): void
    {
        $inventory = $request->query('dashboard_inventory');
        if (is_string($inventory)) {
            DashboardInventoryStatus::filter($assets, $inventory);
        }

        $group = $request->query('chart_group');
        $value = $request->query('chart_value');
        $currency = $request->query('chart_currency');

        if (is_string($currency) && $currency !== '') {
            $matching = self::valuedAssets(Asset::query())->whereRaw(self::AMOUNT.' IS NOT NULL')
                ->whereRaw(self::CURRENCY.' = ?', [...self::currencyBindings(), $currency]);
            if ($group === 'province' && is_string($value)) {
                DashboardLocationProvinces::filter($matching, $value);
            } elseif (is_string($group) && isset(self::VALUE_GROUPS[$group]) && is_string($value)) {
                if ($group === 'department') {
                    abort_unless(Gate::allows('view', User::class), 403);
                    self::joinDepartment($matching);
                }
                self::whereGroup($matching, self::VALUE_GROUPS[$group][0], $value);
            }
            $assets->whereIn('assets.id', $matching->select('assets.id'));

            return;
        }

        if (! is_string($value) || $value === '') {
            return;
        }

        switch ($group) {
            case 'status':
                [$expression, $bindings] = self::statusExpression();
                $matching = self::withStatus(Asset::query())->whereRaw($expression.' = ?', [...$bindings, $value]);
                $assets->whereIn('assets.id', $matching->select('assets.id'));
                break;
            case 'category':
                $matching = self::withCategory(Asset::query());
                self::whereGroup($matching, 'chart_category.id', $value);
                $assets->whereIn('assets.id', $matching->select('assets.id'));
                break;
            case 'province':
                DashboardLocationProvinces::filter($assets, $value);
                break;
            case 'location':
                if ($value === 'none') {
                    $assets->where(fn ($query) => $query->whereNotIn('assets.location_id', Location::query()->select('locations.id'))
                        ->orWhereNull('assets.location_id'));
                } else {
                    self::whereGroup($assets, 'assets.location_id', $value);
                }
                break;
        }
    }

    private static function whereGroup(Builder $query, string $column, string $value): void
    {
        if ($value === 'none') {
            $query->whereNull($column);
        } elseif (ctype_digit($value)) {
            $query->where($column, $value);
        } else {
            $query->whereRaw('1 = 0');
        }
    }
}
