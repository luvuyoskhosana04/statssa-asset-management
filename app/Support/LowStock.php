<?php

namespace App\Support;

use App\Helpers\Helper;
use App\Models\Accessory;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\License;
use App\Models\Location;
use Illuminate\Support\Facades\Gate;

class LowStock
{
    private const SOURCE_MODELS = [
        'consumables' => Consumable::class,
        'accessories' => Accessory::class,
        'components' => Component::class,
        'models' => AssetModel::class,
        'licenses' => License::class,
    ];

    public static function canView(): bool
    {
        return self::viewableTypes() !== [];
    }

    public static function visibleRows(bool $belowMinimum = false): array
    {
        $types = self::viewableTypes();
        if ($types === []) {
            return [];
        }

        return array_values(array_filter(
            Helper::checkLowInventory($belowMinimum),
            fn ($row) => isset($types[$row['type']]),
        ));
    }

    public static function withLocations(array $rows): array
    {
        $types = collect($rows)->groupBy('type');
        $locationIdsByType = [];
        foreach (['accessories', 'components', 'consumables'] as $type) {
            if ($types->has($type)) {
                $locationIdsByType[$type] = self::SOURCE_MODELS[$type]::query()
                    ->whereKey($types[$type]->pluck('id')->all())
                    ->whereNotNull('location_id')->get(['id', 'location_id'])
                    ->mapWithKeys(fn ($item) => [$item->id => [$item->location_id]])->all();
            }
        }
        if ($types->has('models') && Gate::allows('view', Asset::class)) {
            $locationIdsByType['models'] = Asset::notArchived()
                ->whereIn('assets.model_id', $types['models']->pluck('id')->all())
                ->whereNotNull('assets.location_id')->select(['assets.model_id', 'assets.location_id'])
                ->distinct()->get()->groupBy('model_id')
                ->map(fn ($assets) => $assets->pluck('location_id')->all())->all();
        }

        $allLocationIds = collect($locationIdsByType)->flatten()->unique()->values()->all();
        $names = $allLocationIds === [] ? collect() : Location::query()->whereKey($allLocationIds)->pluck('name', 'id');

        return array_map(function ($row) use ($locationIdsByType, $names) {
            $row['locations'] = collect($locationIdsByType[$row['type']][$row['id']] ?? [])
                ->map(fn ($id) => $names->get($id))->filter()->sort(SORT_NATURAL | SORT_FLAG_CASE)->implode(', ');

            return $row;
        }, $rows);
    }

    private static function viewableTypes(): array
    {
        return array_filter(self::SOURCE_MODELS, fn ($model) => Gate::allows('view', $model));
    }
}
