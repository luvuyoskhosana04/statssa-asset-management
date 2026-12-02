<?php

namespace App\Support;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\Company;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Gate;

class CheckoutAcknowledgements
{
    private const TYPES = [
        Asset::class => Asset::class,
        LicenseSeat::class => License::class,
        Accessory::class => Accessory::class,
        Component::class => Component::class,
        Consumable::class => Consumable::class,
    ];

    public static function canView(): bool
    {
        return self::viewableTypes() !== [];
    }

    public static function deadlineDays(): ?int
    {
        $days = (int) Setting::getSettings()?->acknowledgement_due_days;

        return $days > 0 ? $days : null;
    }

    public static function pending(bool $overdueOnly = false, bool $includeDeleted = false): Collection
    {
        $types = self::viewableTypes();
        $days = $overdueOnly ? self::deadlineDays() : null;
        if ($types === [] || ($overdueOnly && $days === null)) {
            return new Collection;
        }

        $query = CheckoutAcceptance::pending()->with([
                'checkoutable' => function (MorphTo $query) use ($overdueOnly) {
                    if (! $overdueOnly) {
                        $query->withTrashed();
                    }
                    $query->morphWith([
                        Asset::class => ['model.category', 'assignedTo', 'company'],
                        Accessory::class => ['category', 'checkouts', 'company'],
                        LicenseSeat::class => ['user', 'license'],
                        Component::class => ['assignedTo', 'company'],
                        Consumable::class => ['company'],
                    ]);
                },
                'assignedTo' => fn ($query) => $overdueOnly ? $query : $query->withTrashed(),
            ])->orderByDesc('checkout_acceptances.created_at');

        if ($overdueOnly || ! Gate::allows('reports.view')) {
            $query->whereIn('checkoutable_type', $types);
        }
        if ($overdueOnly) {
            $query->where('checkout_acceptances.created_at', '<', now()->subDays($days))
                ->whereHas('assignedTo');
        } elseif ($includeDeleted) {
            $query->withTrashed();
        }

        return $query->get()
            ->filter(fn ($acceptance) => $acceptance->checkoutable
                && (! $overdueOnly || ! ($acceptance->checkoutable instanceof LicenseSeat) || $acceptance->checkoutable->license)
                && self::canAccess($acceptance));
    }

    private static function viewableTypes(): array
    {
        if (Gate::allows('reports.view')) {
            return array_keys(self::TYPES);
        }

        return array_keys(array_filter(self::TYPES, fn ($model) => Gate::allows('view', $model)));
    }

    public static function canAccess(CheckoutAcceptance $acceptance): bool
    {
        if (! Company::isFullMultipleCompanySupportEnabled()) {
            return true;
        }

        if (auth()->user()->isSuperUser()) {
            return true;
        }

        // Bypass Eloquent global scopes so cross-company items are still resolved for the check.
        $checkoutableType = $acceptance->checkoutable_type;
        $checkoutable = $checkoutableType::withoutGlobalScopes()->find($acceptance->checkoutable_id);

        // LicenseSeat has no company_id of its own; the parent License carries the company.
        if ($checkoutable instanceof LicenseSeat) {
            $checkoutable = License::withoutGlobalScopes()->find($checkoutable->license_id);
        }

        return Company::isCurrentUserHasAccess($checkoutable);
    }
}
