<?php

namespace App\Support;

use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class OfficeFilter
{
    public const SESSION_KEY = 'office_filter';

    public static function locations(Request $request): Collection
    {
        if (! $request->attributes->has('office_filter.locations')) {
            $request->attributes->set('office_filter.locations', Location::query()
                ->orderBy('name')->orderBy('id')->get(['id', 'name', 'parent_id', 'location_kind', 'state'])->keyBy('id'));
        }

        return $request->attributes->get('office_filter.locations');
    }

    public static function offices(Request $request): Collection
    {
        if (! $request->attributes->has('office_filter.offices')) {
            $offices = self::locations($request)->filter(fn (Location $location) => in_array($location->location_kind, ['head_office', 'provincial', 'district'], true)
                || ($location->location_kind === null && $location->parent_id === null));
            $request->attributes->set('office_filter.offices', $offices);
        }

        return $request->attributes->get('office_filter.offices');
    }

    public static function myOffice(Request $request): ?Location
    {
        return self::officeAncestors($request, $request->user()?->location_id)[0] ?? null;
    }

    /** @return list<Location> Nearest office first. */
    public static function officeAncestors(Request $request, ?int $id): array
    {
        if (! $id) {
            return [];
        }

        $locations = self::locations($request);
        $offices = self::offices($request);
        $visited = [];
        $ancestors = [];
        while ($id && ! isset($visited[$id])) {
            if ($offices->has($id)) {
                $ancestors[] = $offices->get($id);
            }
            $visited[$id] = true;
            $id = $locations->get($id)?->parent_id;
        }

        return $ancestors;
    }

    public static function selected(Request $request): ?Location
    {
        if ($request->bearerToken() || ! $request->hasSession() || ! $request->user() instanceof User
            || ! $request->user()->can('view', Location::class)) {
            return null;
        }

        $preference = $request->session()->get(self::SESSION_KEY);
        if (($preference['user'] ?? null) === $request->user()->getAuthIdentifier()) {
            if ($preference['office'] === 'all') {
                return null;
            }

            return self::offices($request)->get($preference['office']);
        }

        return self::myOffice($request);
    }

    public static function ids(Request $request): ?array
    {
        if ($request->attributes->has('office_filter.ids')) {
            return $request->attributes->get('office_filter.ids');
        }

        $office = self::selected($request);
        if (! $office) {
            $request->attributes->set('office_filter.ids', null);

            return null;
        }

        $children = self::locations($request)->groupBy('parent_id');
        $pending = [$office->id];
        $visited = [];
        while ($pending !== []) {
            $id = array_pop($pending);
            if (! isset($visited[$id])) {
                $visited[$id] = true;
                foreach ($children->get($id, []) as $child) {
                    $pending[] = $child->id;
                }
            }
        }

        $ids = array_keys($visited);
        $request->attributes->set('office_filter.ids', $ids);

        return $ids;
    }

    public static function apply(Builder $query, string $locationColumn): Builder
    {
        $ids = self::ids(request());
        if ($ids !== null) {
            $query->whereIntegerInRaw($locationColumn, $ids);
        }

        return $query;
    }
}
