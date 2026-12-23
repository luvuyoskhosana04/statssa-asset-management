<?php

namespace App\Actions\Projects;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\OrderItem;
use App\Models\Project;
use App\Models\Setting;
use App\Support\OperationalAssetStatuses;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class BuildProjectAnalyticsAction
{
    public static function run(?string $requestedCurrency = null, ?Collection $projects = null, ?string $status = null, ?int $office = null): array
    {
        $canViewAccessories = Gate::allows('view', Accessory::class);
        $includeInventory = $projects !== null;
        $projects ??= Project::query()
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($office, fn ($query) => $query->where(fn ($scope) => $scope->where('location_id', $office)
                ->orWhereHas('assets', fn ($assets) => $assets->where('assets.location_id', $office))))
            ->orderBy('name')->get();
        $projects->loadMissing(['assets' => fn ($query) => $query
            ->when($office, fn ($assets) => $assets->where('assets.location_id', $office))->with(['location', 'status'])]);
        if ($canViewAccessories) {
            $projects->loadMissing(['accessories' => fn ($query) => $query
                ->when($office, fn ($allocations) => $allocations->where('project_accessory_allocations.from_location_id', $office))])
                ->loadMissing(['accessories.location', 'accessories.orderItems' => fn ($query) => $query
                    ->where('qty', '>', 0)->whereNotNull('price')->whereHas('order')->with('order')->latest('id')->limit(1)]);
        }
        $assets = $projects->flatMap->assets->unique('id');
        $purchases = OrderItem::with('order')->where('item_type', Asset::class)->whereIn('item_id', $assets->pluck('id')->all())
            ->where('qty', '>', 0)->whereHas('order')->orderByDesc('id')->get()->unique('item_id')->keyBy('item_id');
        $pending = DB::table('project_issues as i')->join('project_issue_sessions as s', 's.id', '=', 'i.session_id')
            ->join('checkout_acceptances as a', 'a.id', '=', 'i.acceptance_id')
            ->whereIn('s.project_id', $projects->modelKeys())->whereIn('i.asset_id', $assets->pluck('id')->all())
            ->whereNull('i.cancelled_at')->whereNull('a.accepted_at')->whereNull('a.declined_at')
            ->select('s.project_id', 'i.asset_id')->get()->mapWithKeys(fn ($row) => [$row->project_id.':'.$row->asset_id => true]);
        $defaultCurrency = Setting::getSettings()->default_currency ?: trans('presentation.chart_currency_unspecified');
        $currencies = [];
        $stages = ['stock' => 0, 'awaiting' => 0, 'issued' => 0, 'other' => 0];
        $rows = [];
        $exceptions = ['lost' => 0, 'damaged' => 0, 'transit' => 0];
        $exceptionValues = [];
        $pendingReturnValues = [];
        $pendingReturns = 0;
        $overdue = 0;
        $missingCosts = 0;
        $inventory = [];
        $accessoryQuantity = 0;
        $today = today();
        foreach ($projects as $project) {
            $row = ['name' => $project->name, 'url' => route('projects.show', $project), 'amounts' => [], 'risk' => [], 'assets' => $project->assets->count()];
            $assetDetails = [];
            foreach ($project->assets as $asset) {
                $purchase = $purchases->get($asset->id);
                $currency = $purchase?->order?->currency ?: ($asset->location?->currency ?: $defaultCurrency);
                $currencies[$currency] = true;
                $price = $purchase?->price ?? $asset->purchase_cost;
                $cents = $price === null ? 0 : (int) round((float) $price * 100);
                $missingCosts += $price === null ? 1 : 0;
                $row['amounts'][$currency] = ($row['amounts'][$currency] ?? 0) + $cents;
                $awaiting = $pending->has($project->id.':'.$asset->id);
                $exception = OperationalAssetStatuses::exceptionCategory($asset->status?->name)
                    ?? match (mb_strtolower(trim($asset->status?->name ?? ''))) {
                        'awaiting inspection', 'on hold' => 'damaged',
                        default => null,
                    };
                $issued = (bool) $asset->assigned_to && ! $awaiting && $exception !== 'transit';
                $stage = $awaiting ? 'awaiting' : ($issued ? 'issued' : ((int) $asset->status_id === (int) $project->reservation_status_id ? 'stock' : 'other'));
                $stages[$stage]++;
                if ($exception !== null) {
                    $exceptions[$exception]++;
                    $exceptionValues[$exception][$currency] = ($exceptionValues[$exception][$currency] ?? 0) + $cents;
                }
                if ($includeInventory) {
                    $due = $asset->expected_checkin ? Carbon::parse($asset->expected_checkin)->startOfDay() : $project->end_date;
                    $assetDetails[$asset->id] = [
                        'stage' => $stage, 'due' => $due, 'overdue' => $issued && $due?->lt($today),
                        'value' => $price === null ? null : $cents, 'currency' => $currency,
                        'available' => $stage === 'other' && ! $asset->assigned_to && $exception === null
                            && $asset->status?->deployable && ! $asset->status->pending && ! $asset->status->archived,
                    ];
                }
                $pastEndDate = $issued && $project->end_date->lt($today);
                if ($issued) {
                    $pendingReturns++;
                    $pendingReturnValues[$currency] = ($pendingReturnValues[$currency] ?? 0) + $cents;
                }
                if ($pastEndDate) {
                    $overdue++;
                }
                if ($pastEndDate || in_array($exception, ['lost', 'damaged'], true)) {
                    $row['risk'][$currency] = ($row['risk'][$currency] ?? 0) + $cents;
                }
            }
            $accessoryAmounts = [];
            if ($canViewAccessories) {
                foreach ($project->accessories as $accessory) {
                    $quantity = (int) $accessory->pivot->qty;
                    $accessoryQuantity += $quantity;
                    $purchase = $accessory->orderItems->first();
                    if ($purchase) {
                        $currency = $purchase->order?->currency ?: ($accessory->location?->currency ?: $defaultCurrency);
                        $currencies[$currency] = true;
                        $cents = (int) round((float) $purchase->price * $quantity * 100);
                        $accessoryAmounts[$currency] = ($accessoryAmounts[$currency] ?? 0) + $cents;
                        $row['amounts'][$currency] = ($row['amounts'][$currency] ?? 0) + $cents;
                    }
                }
            }
            if ($includeInventory) {
                $inventory[$project->id] = ['amounts' => $row['amounts'], 'accessory_amounts' => $accessoryAmounts, 'assets' => $assetDetails];
            }
            $rows[] = $row;
        }
        if (! $currencies) {
            $currencies[$defaultCurrency] = true;
        }
        $currencies = array_keys($currencies);
        sort($currencies);
        $currency = in_array($requestedCurrency, $currencies, true) ? $requestedCurrency : (in_array($defaultCurrency, $currencies, true) ? $defaultCurrency : $currencies[0]);
        foreach ($rows as &$row) {
            $row['value'] = $row['amounts'][$currency] ?? 0;
            $row['at_risk'] = $row['risk'][$currency] ?? 0;
            unset($row['amounts'], $row['risk']);
        }
        unset($row);
        usort($rows, fn ($a, $b) => $b['value'] <=> $a['value']);

        return ['currency' => $currency, 'currencies' => $currencies, 'projects' => count($rows), 'assets' => $assets->count(),
            'project_statuses' => $projects->countBy('status')->all(),
            'accessories' => $canViewAccessories ? $accessoryQuantity : null,
            'value' => array_sum(array_column($rows, 'value')), 'at_risk' => array_sum(array_column($rows, 'at_risk')),
            'pending_returns' => $pendingReturns, 'overdue' => $overdue, 'missing_costs' => $missingCosts,
            'exceptions' => $exceptions, 'exception_values' => collect($exceptions)
                ->map(fn ($count, $exception) => $exceptionValues[$exception][$currency] ?? 0)->all(),
            'pending_return_value' => $pendingReturnValues[$currency] ?? 0,
            'recorded_statuses' => $assets->countBy(fn ($asset) => $asset->status?->name ?? trans('projects.not_recorded'))->sortDesc()->all(),
            'stages' => $stages, 'rows' => $rows, 'inventory' => $inventory];
    }
}
