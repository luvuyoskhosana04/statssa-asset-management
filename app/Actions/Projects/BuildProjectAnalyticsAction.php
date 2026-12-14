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
            ->when($canViewAccessories, fn ($query) => $query->withSum(['accessories as accessories_count' => fn ($accessories) => $accessories
                ->when($office, fn ($allocations) => $allocations->where('project_accessory_allocations.from_location_id', $office))], 'project_accessory_allocations.qty'))
            ->orderBy('name')->get();
        $projects->loadMissing(['assets' => fn ($query) => $query
            ->when($office, fn ($assets) => $assets->where('assets.location_id', $office))->with(['location', 'status'])]);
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
        $pendingReturns = 0;
        $overdue = 0;
        $missingCosts = 0;
        $inventory = [];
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
                $issued = (bool) $asset->assigned_to && ! $awaiting;
                $stage = $awaiting ? 'awaiting' : ($issued ? 'issued' : ((int) $asset->status_id === (int) $project->reservation_status_id ? 'stock' : 'other'));
                $stages[$stage]++;
                $exception = OperationalAssetStatuses::exceptionCategory($asset->status?->name);
                if ($exception !== null) {
                    $exceptions[$exception]++;
                }
                if ($includeInventory) {
                    $due = $asset->expected_checkin ? Carbon::parse($asset->expected_checkin)->startOfDay() : $project->end_date;
                    $assetDetails[$asset->id] = [
                        'stage' => $stage, 'due' => $due, 'overdue' => $issued && $due?->lt($today),
                        'value' => $price === null ? null : $cents, 'currency' => $currency,
                    ];
                }
                if ($issued) {
                    $pendingReturns++;
                    if ($project->end_date->lt($today)) {
                        $overdue++;
                        $row['risk'][$currency] = ($row['risk'][$currency] ?? 0) + $cents;
                    }
                }
            }
            if ($includeInventory) {
                $inventory[$project->id] = ['amounts' => $row['amounts'], 'assets' => $assetDetails];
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
            'accessories' => $canViewAccessories ? (int) $projects->sum('accessories_count') : null,
            'value' => array_sum(array_column($rows, 'value')), 'at_risk' => array_sum(array_column($rows, 'at_risk')),
            'pending_returns' => $pendingReturns, 'overdue' => $overdue, 'missing_costs' => $missingCosts,
            'exceptions' => $exceptions, 'stages' => $stages, 'rows' => $rows, 'inventory' => $inventory];
    }
}
