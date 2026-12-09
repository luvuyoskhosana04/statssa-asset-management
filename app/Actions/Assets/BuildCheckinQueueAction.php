<?php

namespace App\Actions\Assets;

use App\Models\Accessory;
use App\Models\AccessoryCheckout;
use App\Models\Asset;
use App\Models\Component;
use App\Models\ComponentAssignment;
use App\Models\Setting;
use App\Support\OfficeFilter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class BuildCheckinQueueAction
{
    public static function run(Request $request, Setting $settings): array
    {
        $now = now();
        $end = $now->copy()->addDays(max(0, (int) $settings->due_checkin_days))->endOfDay();
        $view = $request->query('view') === 'list' ? 'list' : 'dashboard';
        $metric = $request->query('metric') === 'value' ? 'value' : 'count';
        $periods = ['due', 'overdue'];
        $assets = [
            'due' => OfficeFilter::apply(Asset::DueForCheckin($settings), 'assets.location_id')->where('assets.expected_checkin', '>=', $now),
            'overdue' => OfficeFilter::apply(Asset::OverdueForCheckin(), 'assets.location_id'),
        ];
        $assignments = [];
        if (Gate::allows('view', Accessory::class)) {
            $assignments['accessories'] = AccessoryCheckout::whereHas('accessory', fn ($query) => OfficeFilter::apply($query, 'accessories.location_id'))
                ->with(['accessory.category', 'accessory.location', 'assignedTo']);
        }
        if (Gate::allows('view', Component::class)) {
            $assignments['components'] = ComponentAssignment::whereHas('component', fn ($query) => $query->withoutTrashed())
                ->whereHas('assets', fn ($query) => OfficeFilter::apply($query->withoutTrashed(), 'assets.location_id'))
                ->with(['component.category', 'component.location', 'assets.location']);
        }

        $requestedItem = $request->query('item');
        $item = is_string($requestedItem) && isset($assignments[$requestedItem]) ? $requestedItem : 'assets';
        if ($item !== 'assets') {
            $periods[] = 'undated';
        }
        $period = in_array($request->query('checkin'), $periods, true) ? $request->query('checkin') : 'due';
        $counts = ['assets' => array_map(fn ($query) => (clone $query)->count(), $assets)];
        $assignmentQueries = [];
        foreach ($assignments as $type => $query) {
            $assignmentQueries[$type] = [
                'due' => (clone $query)->whereBetween('expected_checkin', [$now, $end]),
                'overdue' => (clone $query)->where('expected_checkin', '<', $now),
                'undated' => (clone $query)->whereNull('expected_checkin'),
            ];
            $counts[$type] = array_map(fn ($query) => (clone $query)->count(), $assignmentQueries[$type]);
        }

        $rows = $item === 'assets' ? null : $assignmentQueries[$item][$period]
            ->orderBy('expected_checkin')->orderBy('id')->paginate(20)->withQueryString()->fragment('checkin-returns');

        $age = [];
        $totals = [];
        if ($view === 'dashboard') {
            $age = [
                'overdue' => ['91+' => [0, []], '31–90' => [0, []], '8–30' => [0, []], '0–7' => [0, []]],
                'due' => ['today' => [0, []], '1–3' => [0, []], '4+' => [0, []]],
            ];
            foreach ($assets as $key => $query) {
                $totals[$key] = [];
                foreach ($query->with('location:id,currency')->lazyById(500, 'assets.id', 'id') as $asset) {
                    $days = (int) abs($now->copy()->startOfDay()->diffInDays(Carbon::parse($asset->expected_checkin)->startOfDay()));
                    $bucket = $key === 'due'
                        ? match (true) {
                            $days === 0 => 'today', $days <= 3 => '1–3', default => '4+'
                        }
                    : match (true) {
                        $days >= 91 => '91+', $days >= 31 => '31–90', $days >= 8 => '8–30', default => '0–7'
                    };
                    $age[$key][$bucket][0]++;
                    if ($asset->purchase_cost !== null) {
                        $currency = $asset->location?->currency ?: $settings->default_currency ?: '';
                        $age[$key][$bucket][1][$currency] = ($age[$key][$bucket][1][$currency] ?? 0) + (float) $asset->purchase_cost;
                        $totals[$key][$currency] = ($totals[$key][$currency] ?? 0) + (float) $asset->purchase_cost;
                    }
                }
            }
        }

        return compact('now', 'end', 'view', 'metric', 'periods', 'item', 'period', 'counts', 'rows', 'age', 'totals');
    }
}
