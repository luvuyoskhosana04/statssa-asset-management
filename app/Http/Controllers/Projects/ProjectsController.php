<?php

namespace App\Http\Controllers\Projects;

use App\Actions\Projects\BuildProjectAnalyticsAction;
use App\Helpers\Helper;
use App\Helpers\TableColumnFilters;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProjectAssetRequest;
use App\Http\Requests\SaveProjectRequest;
use App\Models\Accessory;
use App\Models\Asset;
use App\Models\Consumable;
use App\Models\License;
use App\Models\Location;
use App\Models\Project;
use App\Models\Setting;
use App\Models\Statuslabel;
use App\Models\User;
use App\Support\OperationalAssetStatuses;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectsController extends Controller
{
    private const STATUSES = ['active', 'planned', 'suspended', 'ended'];

    public function index(Request $request): View|JsonResponse|StreamedResponse
    {
        $this->authorize('view', Project::class);
        $filters = $request->validate([
            'project_status' => ['nullable', Rule::in(self::STATUSES)],
            'show' => 'nullable|in:ending,attention',
            'office' => 'nullable|integer|min:1',
        ]);
        $office = isset($filters['office']) ? Location::findOrFail($filters['office'])->id : null;
        if (! $request->boolean('table')) {
            $tab = $request->input('tab') === 'analytics' ? 'analytics' : 'projects';
            $request->validate(['currency' => 'nullable|string|max:50']);
            if ($request->boolean('sample')) {
                return view('projects.sample', ['tab' => $tab, 'screen' => $request->input('screen')]);
            }

            $analytics = BuildProjectAnalyticsAction::run($request->input('currency'), status: $filters['project_status'] ?? null, office: $office);
            if ($request->boolean('export')) {
                return response()->streamDownload(function () use ($analytics): void {
                    $file = fopen('php://output', 'w');
                    fputcsv($file, [trans('projects.result_project'), trans('projects.assets'), trans('projects.purchase_value'), trans('projects.analytics_risk'), trans('presentation.chart_currency')], escape: '');
                    foreach ($analytics['rows'] as $row) {
                        $name = preg_match('/^\s*[=+@-]|^[\r\n\t]/u', $row['name']) ? "'".$row['name'] : $row['name'];
                        fputcsv($file, [$name, $row['assets'], number_format($row['value'] / 100, 2, '.', ''), number_format($row['at_risk'] / 100, 2, '.', ''), $analytics['currency']], escape: '');
                    }
                    fclose($file);
                }, 'project-portfolio.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
            }

            return view('projects.index', [
                'tab' => $tab, 'analytics' => $analytics,
                'projectCount' => $analytics['projects'], 'statuses' => self::STATUSES, 'filters' => array_filter($filters),
                'officeOptions' => Location::where(fn ($query) => $query->whereIn('id', Project::select('location_id'))
                    ->orWhereIn('id', Asset::whereIn('id', DB::table('project_asset')->select('asset_id')
                        ->whereIn('project_id', Project::select('id')))->select('location_id')))->orderBy('name')->pluck('name', 'id'),
            ]);
        }
        $request->validate(['search' => 'nullable|string|max:255', 'sort' => 'nullable|string', 'order' => 'nullable|in:asc,desc']);
        $canViewPeople = Gate::allows('view', User::class);
        $canViewAccessories = Gate::allows('view', Accessory::class);
        $query = Project::query()->with('location');
        if ($office) {
            $query->where(fn ($scope) => $scope->where('location_id', $office)
                ->orWhereHas('assets', fn ($assets) => $assets->where('assets.location_id', $office)));
        }
        $today = today();
        if (isset($filters['project_status'])) {
            $query->where('status', $filters['project_status']);
        }
        if (($filters['show'] ?? null) === 'ending') {
            $query->where('status', '!=', 'ended')
                ->whereDate('end_date', '>=', $today)->whereDate('end_date', '<=', $today->copy()->addDays(14));
        }
        if ($canViewPeople) {
            $query->withCount(['members' => fn ($query) => $query->withTrashed()]);
        }
        if ($canViewAccessories) {
            $query->with(['accessories' => fn ($items) => $items
                ->when($office, fn ($allocations) => $allocations->where('project_accessory_allocations.from_location_id', $office))]);
        }
        if ($search = mb_substr(trim((string) $request->input('search')), 0, 255)) {
            $query->where(fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('code', 'like', '%'.$search.'%'));
        }
        $columns = ['name' => 'text', 'start_date' => 'date', 'end_date' => 'date', 'status' => 'text', 'office' => 'text', 'assets_count' => 'number',
            'offices_count' => 'number', 'attention_count' => 'number'];
        if ($canViewPeople) {
            $columns['members_count'] = 'number';
        }
        if ($canViewAccessories) {
            $columns['accessories_count'] = 'number';
        }
        if ($request->boolean('column_filter_meta')) {
            return response()->json(TableColumnFilters::handleRows([], $columns, $request));
        }
        $projects = $query->orderBy('name')->get();
        $inventory = BuildProjectAnalyticsAction::run(projects: $projects, office: $office)['inventory'];
        $recordedAllocationSites = $canViewAccessories
            ? Location::whereIn('id', $projects->flatMap->accessories->pluck('pivot.from_location_id')->filter()->unique())->pluck('id')->flip()
            : collect();
        $rows = $projects->map(function (Project $project) use ($canViewPeople, $canViewAccessories, $inventory, $today, $recordedAllocationSites, $office) {
            $metrics = $inventory[$project->id];
            $assets = collect($metrics['assets']);
            $offices = $project->assets->pluck('location.id');
            if ($canViewAccessories) {
                $offices = $offices->concat($project->accessories->pluck('pivot.from_location_id')->filter(fn ($id) => $recordedAllocationSites->has($id)));
            }
            $row = [
                'name' => $project->name, 'code' => $project->code,
                'start_date' => $project->start_date?->toDateString(), 'end_date' => $project->end_date?->toDateString(),
                'start_display' => $project->start_date?->translatedFormat('d M Y'), 'end_display' => $project->end_date?->translatedFormat('d M Y'),
                'deadline' => $project->status !== 'ended' && $project->end_date?->gte($today)
                    ? trans_choice('projects.days_to_end', (int) $today->diffInDays($project->end_date)) : null,
                'status' => $project->present()->status(), 'status_key' => $project->status,
                'office' => $project->location?->name ?? trans('general.unassigned'),
                'assets_count' => $project->assets->count(), 'view_url' => route('projects.show', $office ? [$project, 'office' => $office] : $project),
                'available_assets_count' => $assets->where('available', true)->count(),
                'assets_by_status' => $project->assets->groupBy(fn ($asset) => $asset->status?->name ?? trans('projects.not_recorded'))
                    ->sortKeys()->map(function ($group, $label) use ($project) {
                        $status = $group->first()->status;
                        $reserved = $status && (int) $status->id === (int) $project->reservation_status_id;

                        return [
                            'label' => $label,
                            'count' => $group->count(),
                            'color' => $status?->color,
                            'tone' => $reserved ? 'reserved' : OperationalAssetStatuses::exceptionCategory($status?->name) ?? $status?->getStatuslabelType(),
                        ];
                    })->values()->all(),
                'purchase_values' => collect($metrics['amounts'])->only($assets->whereNotNull('value')->pluck('currency')->merge(array_keys($metrics['accessory_amounts']))->all())
                    ->sortKeys()->map(fn ($cents, $currency) => Helper::currencyDisplayLabel($currency).' '.number_format($cents / 100, 2))->values()->all(),
                'offices_count' => $offices->filter()->unique()->count(),
                'attention_count' => $assets->filter(fn ($asset) => $asset['overdue'] || $asset['stage'] === 'awaiting')->count(),
            ];
            if ($canViewPeople) {
                $row['members_count'] = $project->members_count;
            }

            if ($canViewAccessories) {
                $row['accessories_count'] = $project->accessories->sum('pivot.qty');
                $row['accessories_url'] = route('projects.show', [$project, 'tab' => 'accessories']);
            }

            return $row;
        });
        if (($filters['show'] ?? null) === 'attention') {
            $rows = $rows->where('attention_count', '>', 0)->values();
        }
        $sort = $request->input('sort', 'name');
        if (is_string($sort) && isset($columns[$sort])) {
            $rows = $rows->sortBy($sort, $columns[$sort] === 'number' ? SORT_NUMERIC : SORT_NATURAL | SORT_FLAG_CASE, $request->input('order') === 'desc')->values();
        }

        return response()->json(TableColumnFilters::handleRows($rows->all(), $columns, $request));
    }

    public function create(): View
    {
        abort(403, trans('projects.directory_readonly'));
    }

    public function edit(Project $project): View
    {
        abort(403, trans('projects.directory_readonly'));
    }

    public function store(SaveProjectRequest $request): RedirectResponse
    {
        abort(403, trans('projects.directory_readonly'));
    }

    public function update(SaveProjectRequest $request, Project $project): RedirectResponse
    {
        abort(403, trans('projects.directory_readonly'));
    }

    public function show(Request $request, Project $project): View|StreamedResponse
    {
        $this->authorize('view', $project);
        $tabs = ['locations', 'people', 'assets', 'dispatches', 'accessories', 'consumables', 'licence_seats', 'kits', 'history'];
        $tab = in_array($request->input('tab'), $tabs, true) ? $request->input('tab') : 'assets';
        if ($tab === 'people') {
            $this->authorize('view', User::class);
        }
        if ($tab === 'accessories') {
            $this->authorize('view', Accessory::class);
        }
        $canViewDispatches = Gate::allows('checkout', Asset::class) || Gate::allows('checkout', Accessory::class);
        $canViewStock = [
            'consumables' => Gate::allows('view', Consumable::class),
            'licence_seats' => Gate::allows('view', License::class),
            'kits' => Gate::allows('view', Asset::class),
        ];
        abort_if(($tab === 'dispatches' && ! $canViewDispatches) || (isset($canViewStock[$tab]) && ! $canViewStock[$tab]), 403);
        $dispatchQuery = $canViewDispatches ? DB::table('bulk_checkout_batches')
            ->where('project_id', $project->id)->where('mode', 'location')
            ->when(! $request->user()->isSuperUser(), fn ($query) => $query->where('created_by', $request->user()->id)) : null;
        $dispatches = $tab === 'dispatches' ? $dispatchQuery->latest()->paginate(20)->appends(['tab' => 'dispatches']) : null;
        $sendingLocations = $dispatches ? Location::whereIn('id', $dispatches->pluck('source_location_id')->filter())->pluck('name', 'id') : collect();
        $filters = array_filter($request->validate([
            'stage' => 'nullable|in:stock,awaiting,issued,other,attention',
            'search' => 'nullable|string|max:255',
            'office' => 'nullable|integer|min:0',
            'employee' => 'nullable|integer|min:1',
        ]), fn ($value) => $value !== null && $value !== '');
        $project->load(['company', 'location', 'assets' => fn ($query) => $query
            ->with(['model.category', 'status', 'location', 'assignedTo'])->orderBy('asset_tag')]);
        $inventory = BuildProjectAnalyticsAction::run(projects: $project->newCollection([$project]))['inventory'][$project->id];
        $assetDetails = collect($inventory['assets']);
        $canViewEmployees = Gate::allows('view', User::class);
        $canViewAccessories = Gate::allows('view', Accessory::class);
        $members = $tab === 'people' ? $project->members()->withTrashed()->with('location')->orderBy('first_name')->paginate(20) : null;
        $employee = null;
        if ($tab === 'people' && isset($filters['employee'])) {
            $employee = $project->members()->withTrashed()->with('location')->where('users.id', $filters['employee'])->first();
            abort_if($employee === null, 404);
        }
        $accessories = $canViewAccessories ? $project->accessories->loadMissing('category')->sortBy('name') : collect();
        $accessoryValues = $inventory['accessory_amounts'];
        $totalValues = collect($inventory['amounts'])->only($assetDetails->whereNotNull('value')->pluck('currency')->merge(array_keys($accessoryValues))->all())->sortKeys();
        $allocationLocations = Location::whereIn('id', $accessories->pluck('pivot.from_location_id')->filter()->unique())->get()->keyBy('id');
        $officeAccessories = $accessories->groupBy(fn ($accessory) => $allocationLocations->get($accessory->pivot->from_location_id)?->id ?? 0);
        $defaultCurrency = Setting::getSettings()->default_currency ?: trans('presentation.chart_currency_unspecified');
        $officeAccessoryValues = $officeAccessories->map(fn ($items) => $items->filter(fn ($item) => $item->orderItems->isNotEmpty())
            ->groupBy(fn ($item) => $item->orderItems->first()->order?->currency ?: ($item->location?->currency ?: $defaultCurrency))
            ->map(fn ($group) => $group->sum(fn ($item) => (int) round($item->orderItems->first()->price * $item->pivot->qty * 100))));
        $officeIds = $project->assets->pluck('location.id')->concat($allocationLocations->keys())->filter()->unique();
        $locations = $tab === 'locations' ? $project->assets->groupBy(fn ($asset) => $asset->location?->id ?? 0)
            ->union($allocationLocations->map(fn () => collect())) : collect();
        if ($tab === 'locations' && $accessories->contains(fn ($accessory) => ! $allocationLocations->has($accessory->pivot->from_location_id))) {
            $locations = $locations->union([0 => collect()]);
        }
        $assets = $project->assets;
        if ($tab === 'assets') {
            $search = mb_strtolower(trim($filters['search'] ?? ''));
            $assets = $assets->filter(function ($asset) use ($assetDetails, $filters, $search) {
                $detail = $assetDetails[$asset->id];
                $stage = $filters['stage'] ?? null;

                return (! isset($filters['office']) || $filters['office'] == ($asset->location?->id ?? 0))
                    && ($stage === null || ($stage === 'attention' ? $detail['overdue'] || $detail['stage'] === 'awaiting' : $detail['stage'] === $stage))
                    && ($search === '' || collect([$asset->asset_tag, $asset->serial, $asset->name, $asset->model?->name])
                        ->contains(fn ($value) => str_contains(mb_strtolower((string) $value), $search)));
            });
        }

        if ($tab === 'assets' && isset($filters['office']) && $request->boolean('export')) {
            return response()->streamDownload(function () use ($assets, $assetDetails): void {
                $file = fopen('php://output', 'w');
                fputcsv($file, [
                    trans('general.asset_tag'), trans('general.serial_number'), trans('general.asset_model'),
                    trans('general.status'), trans('projects.office'), trans('projects.purchase_value'),
                    trans('presentation.chart_currency'), trans('projects.return_by'),
                ], escape: '');
                foreach ($assets as $asset) {
                    $detail = $assetDetails[$asset->id];
                    $values = [$asset->asset_tag, $asset->serial, $asset->model?->name, $asset->status?->name, $asset->location?->name];
                    $safeValues = array_map(fn ($value) => preg_match('/^\s*[=+@-]|^[\r\n\t]/u', (string) $value) ? "'".$value : $value, $values);
                    fputcsv($file, [
                        ...$safeValues,
                        $detail['value'] === null ? null : number_format($detail['value'] / 100, 2, '.', ''),
                        $detail['value'] === null ? null : $detail['currency'],
                        ($asset->assigned_to || $asset->expected_checkin) ? $detail['due']?->toDateString() : null,
                    ], escape: '');
                }
                fclose($file);
            }, 'project-office-assets.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('projects.show', compact('project', 'tab', 'tabs', 'assets', 'members', 'employee', 'accessories', 'assetDetails', 'locations', 'allocationLocations', 'filters', 'dispatches', 'sendingLocations', 'canViewStock', 'accessoryValues', 'totalValues') + [
            'employeeDeclines' => $employee ? DB::table('project_issues as issue')
                ->join('project_issue_sessions as session', 'session.id', '=', 'issue.session_id')
                ->join('checkout_acceptances as acceptance', 'acceptance.id', '=', 'issue.acceptance_id')
                ->where('session.project_id', $project->id)->where('issue.user_id', $employee->id)->whereNotNull('acceptance.declined_at')->count() : null,
            'defaultCurrency' => $defaultCurrency,
            'officeAccessories' => $officeAccessories,
            'officeAccessoryValues' => $officeAccessoryValues,
            'counts' => [
                'locations' => $officeIds->count(),
                'people' => $canViewEmployees ? ($members?->total() ?? $project->members()->withTrashed()->count()) : null,
                'assets' => $project->assets->count(),
                'accessories' => $canViewAccessories ? $accessories->sum('pivot.qty') : null,
                'dispatches' => $dispatches?->total() ?? $dispatchQuery?->count(),
            ],
            'events' => $tab === 'history' ? DB::table('project_events')->where('project_id', $project->id)->orderByDesc('id')->paginate(30) : null,
        ]);
    }

    public function member(ProjectAssetRequest $request, Project $project): RedirectResponse
    {
        abort(403, trans('projects.directory_readonly'));
    }

    public function removeMember(ProjectAssetRequest $request, Project $project, int $user): RedirectResponse
    {
        abort(403, trans('projects.directory_readonly'));
    }

    public function reserve(ProjectAssetRequest $request, Project $project): RedirectResponse
    {
        $identifiers = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\r\n]+/', $request->input('identifiers'))))));
        if (! count($identifiers) || count($identifiers) > 100) {
            throw ValidationException::withMessages(['identifiers' => trans('projects.reserve_limit')]);
        }
        DB::transaction(function () use ($project, $identifiers): void {
            $project = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            if (! in_array($project->status, ['active', 'planned'])) {
                throw ValidationException::withMessages(['identifiers' => trans('projects.project_unavailable')]);
            }
            $matches = [];
            foreach ($identifiers as $identifier) {
                $found = Asset::where(fn ($q) => $q->where('asset_tag', $identifier)->orWhere('serial', $identifier))->get();
                if ($found->count() !== 1) {
                    throw ValidationException::withMessages(['identifiers' => trans('projects.no_unique_asset', ['value' => $identifier])]);
                }
                $matches[] = $found->first()->id;
            }
            $assets = Asset::whereIn('id', $matches)->orderBy('id')->lockForUpdate()->get();
            $status = $project->reservation_status_id ? Statuslabel::find($project->reservation_status_id) : null;
            if (! $status) {
                $status = new Statuslabel(['name' => 'Reserved for project '.$project->code, 'deployable' => 0, 'pending' => 0, 'archived' => 0, 'created_by' => auth()->id()]);
                if (! $status->save()) {
                    throw ValidationException::withMessages($status->getErrors()->toArray());
                }
                $project->reservation_status_id = $status->id;
                $project->saveOrFail();
            }
            foreach ($assets as $asset) {
                $this->authorize('update', $asset);
                if (! $asset->availableForCheckout() || DB::table('project_asset')->where('asset_id', $asset->id)->exists() || ! $asset->canCheckoutTo($project)) {
                    throw ValidationException::withMessages(['identifiers' => trans('projects.asset_unavailable', ['value' => $asset->asset_tag])]);
                }
                $project->assets()->attach($asset->id, ['original_status_id' => $asset->status_id, 'reserved_by' => auth()->id()]);
                $asset->status_id = $status->id;
                if (! $asset->save()) {
                    throw ValidationException::withMessages($asset->getErrors()->toArray());
                }
                $this->event($project, 'reserved', $asset->asset_tag);
            }
        }, 3);

        return redirect()->route('projects.show', $project)->with('success', trans('projects.reserved'));
    }

    public function release(ProjectAssetRequest $request, Project $project, int $asset): RedirectResponse
    {
        DB::transaction(function () use ($project, $asset): void {
            $project = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $asset = $project->assets()->where('assets.id', $asset)->lockForUpdate()->firstOrFail();
            $this->authorize('update', $asset);
            if ($asset->assigned_to || DB::table('project_issues')->where('asset_id', $asset->id)->whereNull('handed_over_at')->whereNull('cancelled_at')->whereIn('session_id', DB::table('project_issue_sessions')->where('project_id', $project->id)->select('id'))->exists()) {
                throw ValidationException::withMessages(['asset_id' => trans('projects.return_first')]);
            }
            if ((int) $asset->status_id === (int) $project->reservation_status_id) {
                $status = Statuslabel::find($asset->pivot->original_status_id);
                if (! $status || ! $status->deployable || $status->archived) {
                    throw ValidationException::withMessages(['asset_id' => trans('projects.restore_status')]);
                }
                $asset->status_id = $status->id;
                if (! $asset->save()) {
                    throw ValidationException::withMessages($asset->getErrors()->toArray());
                }
            }
            $project->assets()->detach($asset->id);
            $this->event($project, 'released', $asset->asset_tag);
        });

        return redirect()->route('projects.show', $project)->with('success', trans('projects.released'));
    }

    private function event(Project $project, string $action, string $description): void
    {
        DB::table('project_events')->insert(['project_id' => $project->id, 'actor_id' => auth()->id(), 'action' => $action, 'description' => $description, 'created_at' => now(), 'updated_at' => now()]);
    }
}
