<?php

namespace App\Support;

use App\Models\Location;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class DashboardLocationProvinces
{
    public const UNSPECIFIED = '_unspecified';

    public static function resolve(Collection $locations): array
    {
        $byId = $locations->keyBy('id');
        $provinces = [];
        foreach ($locations as $location) {
            $seen = [];
            for ($place = $location; $place && ! isset($seen[$place->id]); $place = $byId->get($place->parent_id)) {
                $seen[$place->id] = true;
                $label = trim((string) $place->state);
                $key = Str::slug($label);
                if ($key !== '') {
                    [$key, $label] = match ($key) {
                        'kzn', 'kwazulu-natal', 'kwazulunatal' => ['kwazulu-natal', 'KwaZulu-Natal'],
                        'orange-free-state', 'free-state' => ['free-state', 'Free State'],
                        default => [$key, $label],
                    };
                    $provinces[$location->id] = ['key' => $key, 'label' => $label];
                    break;
                }
            }
        }

        return $provinces;
    }

    public static function filter(Builder $assets, string $province): void
    {
        $provinces = self::resolve(Location::query()->get(['id', 'parent_id', 'state']));
        if ($province === self::UNSPECIFIED) {
            $assets->where(fn ($query) => $query->whereNull('assets.location_id')
                ->orWhereIntegerNotInRaw('assets.location_id', array_keys($provinces)));

            return;
        }

        $ids = array_keys(array_filter($provinces, fn ($row) => $row['key'] === $province));
        $assets->whereIntegerInRaw('assets.location_id', $ids);
    }
}
