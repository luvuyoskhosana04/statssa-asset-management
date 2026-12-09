<?php

namespace App\Support;

use App\Models\Location;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class DashboardLocationProvinces
{
    public const UNSPECIFIED = '_unspecified';

    public const PROVINCES = [
        'eastern-cape' => 'Eastern Cape',
        'free-state' => 'Free State',
        'gauteng' => 'Gauteng',
        'kwazulu-natal' => 'KwaZulu-Natal',
        'limpopo' => 'Limpopo',
        'mpumalanga' => 'Mpumalanga',
        'north-west' => 'North West',
        'northern-cape' => 'Northern Cape',
        'western-cape' => 'Western Cape',
    ];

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
                    $key = match ($key) {
                        'kzn', 'kwazulunatal', 'kwa-zulu-natal' => 'kwazulu-natal',
                        'orange-free-state' => 'free-state',
                        default => $key,
                    };
                    $provinces[$location->id] = ['key' => $key, 'label' => self::PROVINCES[$key] ?? $label];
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
