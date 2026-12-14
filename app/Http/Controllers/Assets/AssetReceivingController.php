<?php

namespace App\Http\Controllers\Assets;

use App\Actions\Assets\CreateReceivedAssetsAction;
use App\Actions\Assets\SaveReceivingBatchAction;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\CheckIntakeBarcodeRequest;
use App\Http\Requests\CreateReceivedAssetsRequest;
use App\Http\Requests\LookupReceivingAssetRequest;
use App\Http\Requests\LookupReceivingOrderRequest;
use App\Http\Requests\ReceiptHistoryRequest;
use App\Http\Requests\ReceiveAssetRequest;
use App\Http\Requests\SaveReceivingBatchRequest;
use App\Http\Requests\SaveReceivingDraftRequest;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Company;
use App\Models\Location;
use App\Models\Setting;
use App\Models\Statuslabel;
use App\Support\DashboardLocationProvinces;
use App\Support\OfficeFilter;
use App\Support\ReceivingOrderDetails;
use App\Support\ReceivingSample;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AssetReceivingController extends Controller
{
    private function awaitingReceipt(): Builder
    {
        return Asset::pending()->whereNull('assigned_to')->whereNotIn('assets.id', DB::table('asset_receipts')->select('asset_id'));
    }

    private function visibleReceipts(): QueryBuilder
    {
        $query = DB::table('asset_receipts as ri')->join('asset_receipt_batches as rb', 'rb.id', '=', 'ri.batch_id');
        if (! auth()->user()->hasAccess('superuser')) {
            $query->whereIn('ri.asset_id', Asset::withTrashed()->select('assets.id'));
        }

        return $query;
    }

    public function index(ReceiptHistoryRequest $request): View
    {
        $search = trim((string) $request->validated('q', ''));
        $filters = $request->safe()->only(['from', 'to', 'location']);
        if (! empty($filters['from']) && ! empty($filters['to']) && $filters['from'] > $filters['to']) {
            [$filters['from'], $filters['to']] = [$filters['to'], $filters['from']];
        }
        if ($request->boolean('sample')) {
            $receipts = collect($request->session()->get('receiving_sample') ?: [])
                ->concat(ReceivingSample::receipts())->map(fn ($receipt) => (object) $receipt);
            $locations = $receipts->pluck('location_name')->unique()->sort();
            $sampleReceipt = $receipts->firstWhere('reference', $request->validated('receipt'));
            $matches = $receipts->filter(function ($receipt) use ($search, $filters) {
                $date = substr($receipt->created_at, 0, 10);

                return (empty($filters['location']) || $receipt->location_name === $filters['location'])
                    && (empty($filters['from']) || $date >= $filters['from'])
                    && (empty($filters['to']) || $date <= $filters['to'])
                    && ($search === '' || Str::contains(implode(' ', [$receipt->reference, $receipt->receiver_name, ...$receipt->asset_tags]), $search, true));
            });
            $page = LengthAwarePaginator::resolveCurrentPage();
            $batches = new LengthAwarePaginator($matches->forPage($page, 20), $matches->count(), 20, $page, ['path' => $request->url()]);

            return view('hardware.receive-tag-sample', compact('batches', 'search', 'filters', 'locations', 'sampleReceipt'));
        }

        $query = $this->visibleReceipts();
        $locations = (clone $query)->whereNotNull('rb.location_name')->distinct()->orderBy('rb.location_name')->pluck('rb.location_name');
        if (! empty($filters['from'])) {
            $query->where('rb.created_at', '>=', $filters['from'].' 00:00:00');
        }
        if (! empty($filters['to'])) {
            $query->where('rb.created_at', '<', Carbon::parse($filters['to'])->addDay()->toDateString().' 00:00:00');
        }
        if (! empty($filters['location'])) {
            $query->where('rb.location_name', $filters['location']);
        }
        if ($search !== '') {
            $matches = $this->visibleReceipts()->where(function ($q) use ($search) {
                foreach (['ri.serial', 'ri.asset_tag', 'ri.previous_tag', 'ri.model_name', 'ri.order_number', 'rb.receiver_name'] as $column) {
                    $q->orWhere($column, 'like', '%'.addcslashes($search, '%_\\').'%');
                }
                if (preg_match('/^(?:RCV-)?0*(\d+)$/i', $search, $match)) {
                    $q->orWhere('rb.id', (int) $match[1]);
                }
            })->select('ri.batch_id');
            $query->whereIn('rb.id', $matches);
        }
        $columns = ['rb.id', 'rb.receiver_name', 'rb.received_by', 'rb.created_at', 'rb.status_name', 'rb.location_name'];
        $configuredSize = (int) Setting::getSettings()->per_page;
        $defaultSize = $configuredSize > 0 ? $configuredSize : 20;
        $maxResults = (int) config('app.max_results');
        $pageSizes = collect([10, 20, 30, 50, 100, 150, 200, $defaultSize])
            ->when($maxResults > 200, fn ($sizes) => $sizes->push(500))
            ->when($maxResults > 500, fn ($sizes) => $sizes->push($maxResults))
            ->unique()->sort()->values();
        $requestedSize = (int) $request->validated('per_page', $defaultSize);
        $pageSize = $pageSizes->containsStrict($requestedSize) ? $requestedSize : $defaultSize;
        $batches = $query->select($columns)->selectRaw('COUNT(ri.id) AS item_count')->groupBy($columns)
            ->orderByDesc('rb.created_at')->orderByDesc('rb.id')->paginate($pageSize)
            ->appends(['q' => $search, 'per_page' => $pageSize] + $filters);

        return view('hardware.receive-tag', compact('batches', 'search', 'filters', 'locations', 'pageSizes'));
    }

    public function finishSample(Request $request): JsonResponse
    {
        $this->authorize('receive', Asset::class);
        $this->authorize('view', Asset::class);
        $receipt = $request->validate([
            'location' => ['required', 'in:head,durban'],
            'asset_tags' => ['required', 'array', 'list', 'min:2', 'max:202'],
            'asset_tags.*' => ['required', 'string', 'max:255', 'distinct:ignore_case'],
        ]);
        $request->session()->put('receiving_sample', [[
            'reference' => 'RCV-20261130-004',
            'created_at' => Carbon::parse('2026-11-30 14:31:00')->addMinutes(2 * (count($receipt['asset_tags']) - 1))->toDateTimeString(),
            'receiver_name' => 'Admin User',
            'item_count' => count($receipt['asset_tags']),
            'location_name' => $receipt['location'] === 'head' ? 'Head Office' : 'Durban Office',
            'asset_tags' => $receipt['asset_tags'],
        ]]);

        return response()->json(Helper::formatStandardApiResponse('success', ['history_url' => route('hardware.receive.index', ['sample' => 1])]));
    }

    public function create(Request $request, ?string $draft = null): View
    {
        $this->authorize('receive', Asset::class);
        $this->authorize('view', Asset::class);

        if (! $draft && ($request->boolean('sample') || $request->query('layout') === 'scan')) {
            $sample = $request->boolean('sample');
            $activeOffice = $sample ? null : OfficeFilter::selected($request);
            $locationGroups = $sample
                ? [
                    trans('presentation.location_kind_head_office') => [['id' => 'head', 'name' => 'Head Office']],
                    trans('presentation.location_kind_provincial').' · '.DashboardLocationProvinces::PROVINCES['kwazulu-natal'] => [['id' => 'durban', 'name' => 'Durban Office']],
                ]
                : $this->scanLocationGroups($request);
            $models = $sample
                ? collect([(object) ['id' => 'latitude', 'name' => 'Dell Latitude 7450']])
                : AssetModel::whereHas('category', fn ($q) => $q->where('category_type', 'asset'))->orderBy('name')->get(['id', 'name']);
            $defaultOffice = $sample ? 'head' : ($activeOffice ?? OfficeFilter::myOffice($request))?->id;
            $defaultStatus = $sample ? null : Statuslabel::where('archived', 0)->where('name', 'Available')->latest('id')->value('id');
            $conditions = collect(CreateReceivedAssetsRequest::CONDITIONS)->mapWithKeys(
                fn ($condition) => [$condition => trans($condition === 'fair' ? 'intake.condition_fair' : 'presentation.receive_condition_'.$condition)]
            );

            return view('hardware.receive-scan', compact('sample', 'locationGroups', 'models', 'defaultOffice', 'defaultStatus', 'conditions'));
        }

        $savedDraft = $draft ? DB::table('asset_receiving_drafts')->where('id', $draft)->where('user_id', auth()->id())->first() : null;
        abort_if($draft && ! $savedDraft, 404);

        $outcomeLabels = [
            'Available' => 'intake.outcome_available',
            'Pending' => 'intake.outcome_pending',
            'Assigned / In Use' => 'intake.outcome_assigned',
        ];
        $statusIds = Statuslabel::where('archived', 0)->whereIn('name', array_keys($outcomeLabels))
            ->orderByDesc('id')->pluck('id', 'name')->map(fn ($id) => (int) $id);
        $outcomes = collect($outcomeLabels)->mapWithKeys(
            fn ($label, $name) => $statusIds->has($name) ? [$statusIds[$name] => trans($label)] : []
        );
        $activeOffice = OfficeFilter::selected($request);
        $defaultOffice = $activeOffice ?? OfficeFilter::myOffice($request);
        $offices = $activeOffice ? collect([$activeOffice]) : OfficeFilter::offices($request);
        $officeDetails = Location::whereKey($offices->pluck('id'))->with(['manager.department', 'parent.manager.department'])
            ->get()->mapWithKeys(fn (Location $office) => [$office->id => $office->receivingRoomDetails()]);
        $draftData = $savedDraft ? json_decode($savedDraft->payload, true) : null;
        if (! empty($draftData['location_id'])) {
            $draftOffice = collect(OfficeFilter::officeAncestors($request, (int) $draftData['location_id']))
                ->first(fn (Location $office) => $offices->contains('id', $office->id));
            $draftData['location_id'] = $draftOffice?->id;
        }

        return view('hardware.receive-batch-create', [
            'savedDraft' => $draftData,
            'models' => AssetModel::whereHas('category', fn ($q) => $q->where('category_type', 'asset'))->orderBy('name')->get(['id', 'name', 'model_number']),
            'companies' => Company::orderBy('name')->get(['id', 'name']),
            'outcomes' => $outcomes,
            'offices' => $offices,
            'defaultOffice' => $defaultOffice,
            'officeDetails' => $officeDetails,
            'orderNumbers' => Asset::whereNotNull('order_number')->where('order_number', '!=', '')
                ->distinct()->orderBy('order_number')->limit(100)->pluck('order_number'),
            'conditions' => CreateReceivedAssetsRequest::CONDITIONS,
            'conditionLabels' => collect(CreateReceivedAssetsRequest::supportedConditions())->mapWithKeys(
                fn ($condition) => [$condition => trans($condition === 'fair' ? 'intake.condition_fair' : 'presentation.receive_condition_'.$condition)]
            ),
            'defaultStatus' => $statusIds->get('Available'),
        ]);
    }

    private function scanLocationGroups(Request $request): array
    {
        $locations = OfficeFilter::locations($request);
        $scope = OfficeFilter::ids($request);
        $provinces = DashboardLocationProvinces::resolve($locations);
        $offices = OfficeFilter::offices($request);
        $groups = [];

        foreach ($scope === null ? $locations : $locations->only($scope) as $location) {
            if (! $offices->has($location->id) && $location->location_kind !== 'room') {
                continue;
            }

            $office = OfficeFilter::officeAncestors($request, $location->id)[0] ?? null;
            $kind = $office?->location_kind ?? ($office ? 'general' : 'room');
            $province = $provinces[$location->id]['label'] ?? null;
            $label = trans('presentation.location_kind_'.$kind);
            if ($province && $kind !== 'head_office') {
                $label .= ' · '.$province;
            }

            $name = $office && $office->id !== $location->id
                ? $office->name.' · '.$location->name
                : $location->name;
            $groups[$label][] = ['id' => $location->id, 'name' => $name];
        }

        return $groups;
    }

    public function orderDetails(LookupReceivingOrderRequest $request): JsonResponse
    {
        $data = $request->validated();

        return response()->json(ReceivingOrderDetails::forNumber(trim($data['order_number']), isset($data['company_id']) ? (int) $data['company_id'] : null));
    }

    public function saveDraft(SaveReceivingDraftRequest $request): JsonResponse
    {
        $data = $request->validated();
        $id = strtolower($data['request_key']);
        abort_if(DB::table('asset_receiving_drafts')->where('id', $id)->where('user_id', '!=', $request->user()->id)->exists(), 403);
        abort_if(DB::table('asset_receipt_batches')->where('request_key', $id)->exists(), 409);
        $version = (int) ($data['version'] ?? 1);
        $payload = ['version' => $version, 'request_key' => $id, 'company_id' => $data['company_id'] ?? '', 'items' => array_map(fn ($item) => array_merge(
            ['asset_tag' => $item['asset_tag'] ?? '', 'model_id' => $item['model_id'] ?? null],
            $version === 2 ? ['id' => $item['id'] ?? (string) \Illuminate\Support\Str::uuid(), 'serial' => $item['serial'] ?? '', 'stage' => $item['stage'] ?? 'pending'] : [],
            isset($item['delivery']) ? ['delivery' => $item['delivery']] : []
        ), $data['items'])];
        $payload += array_intersect_key($data, array_flip([
            'status_id', 'location_id', 'order_number', 'condition', 'expected', 'delivery',
            'model_id', 'supplier_id', 'purchase_date', 'unit_price',
        ]));
        DB::table('asset_receiving_drafts')->updateOrInsert(['id' => $id, 'user_id' => $request->user()->id], [
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'item_count' => count($data['items']), 'updated_at' => now(),
        ]);

        return response()->json(Helper::formatStandardApiResponse('success', [
            'draft_id' => $id, 'history_url' => route('hardware.receive.index', ['tab' => 'drafts']),
        ], trans('intake.draft_saved')));
    }

    public function discardDraft(string $draft): JsonResponse
    {
        $this->authorize('receive', Asset::class);
        $this->authorize('view', Asset::class);
        DB::table('asset_receiving_drafts')->where('id', $draft)->where('user_id', auth()->id())->delete();

        return response()->json(Helper::formatStandardApiResponse('success', null));
    }

    public function checkBarcode(CheckIntakeBarcodeRequest $request): JsonResponse
    {
        $barcode = trim($request->validated('barcode'));
        $exists = DB::table('assets')->where('asset_tag', $barcode)->orWhere('serial', $barcode)->exists()
            || DB::table('asset_receipts')->where('asset_tag', $barcode)->orWhere('serial', $barcode)->exists();

        return response()->json(Helper::formatStandardApiResponse('success', ['available' => ! $exists],
            $exists ? trans('intake.exists', ['barcode' => $barcode]) : trans('intake.barcode_available')));
    }

    public function storeNewBatch(CreateReceivedAssetsRequest $request): JsonResponse
    {
        $payload = CreateReceivedAssetsAction::run($request->user(), $request->validated());
        DB::table('asset_receiving_drafts')->where('id', strtolower($request->validated('request_key')))->where('user_id', $request->user()->id)->delete();
        $payload['history_url'] = route('hardware.receive.index').'#receipt-batch-'.$payload['batch_id'];
        $payload['view_url'] = route('hardware.receive.show', ['batchId' => $payload['batch_id']]);
        $request->session()->flash('success', trans('presentation.receive_batch_saved', ['count' => $payload['item_count']]));

        return response()->json(Helper::formatStandardApiResponse('success', $payload, trans('presentation.receive_batch_saved', ['count' => $payload['item_count']])));
    }

    public function show(int $batchId): View
    {
        abort_unless(auth()->user()->can('update', Asset::class) || (auth()->user()->can('receive', Asset::class) && auth()->user()->can('view', Asset::class)), 403);
        $items = $this->visibleReceipts()->where('rb.id', $batchId)->orderBy('ri.id')->get(['ri.*']);
        abort_if($items->isEmpty(), 404);
        $batch = DB::table('asset_receipt_batches')->where('id', $batchId)->first();
        $assetLinks = Asset::whereIn('id', $items->pluck('asset_id'))->pluck('id')->all();

        return view('hardware.receive-batch-show', compact('batch', 'items', 'assetLinks'));
    }

    public function lookup(LookupReceivingAssetRequest $request): JsonResponse
    {
        $matches = Asset::where('serial', trim($request->validated('serial')))->limit(2)->get();
        if ($matches->count() !== 1) {
            throw ValidationException::withMessages(['serial' => trans('presentation.receive_serial_unmatched')]);
        }
        $asset = $matches->first();
        $this->authorize('update', $asset);
        if (! $this->awaitingReceipt()->whereKey($asset->id)->exists() || ($request->filled('order_number') && $asset->order_number !== $request->input('order_number'))) {
            throw ValidationException::withMessages(['serial' => trans('presentation.receive_not_waiting')]);
        }
        $token = Crypt::encryptString(json_encode([
            'id' => $asset->id, 'user' => $request->user()->id,
            'version' => hash('sha256', json_encode($asset->getRawOriginal())),
            'expires' => $request->boolean('for_batch') ? now()->addHours(4)->timestamp : now()->addMinutes(15)->timestamp,
        ], JSON_THROW_ON_ERROR));

        return response()->json(Helper::formatStandardApiResponse('success', [
            'id' => $asset->id, 'serial' => $asset->serial, 'asset_tag' => $asset->asset_tag,
            'name' => $asset->name, 'model' => $asset->model?->name, 'receipt_token' => $token,
        ], trans('presentation.receive_matched')));
    }

    public function storeBatch(SaveReceivingBatchRequest $request): JsonResponse
    {
        $payload = SaveReceivingBatchAction::run($request->user(), $request->validated());
        $payload['history_url'] = route('hardware.receive.index').'#receipt-batch-'.$payload['batch_id'];
        $payload['view_url'] = route('hardware.receive.show', ['batchId' => $payload['batch_id']]);
        $request->session()->flash('success', trans('presentation.receive_batch_saved', ['count' => $payload['item_count']]));

        return response()->json(Helper::formatStandardApiResponse('success', $payload, trans('presentation.receive_batch_saved', ['count' => $payload['item_count']])));
    }

    public function store(ReceiveAssetRequest $request, int $assetId): JsonResponse
    {
        $data = $request->validated();
        $payload = SaveReceivingBatchAction::run($request->user(), [
            'request_key' => (string) Str::uuid(), 'status_id' => $data['status_id'], 'location_id' => $data['location_id'] ?? null,
            'items' => [array_merge($data, ['asset_id' => $assetId])],
        ]);
        $item = $payload['items'][0];
        $item['waiting'] = $this->awaitingReceipt()->count();
        $item['batch_id'] = $payload['batch_id'];

        return response()->json(Helper::formatStandardApiResponse('success', $item, trans('presentation.receive_saved')));
    }
}
