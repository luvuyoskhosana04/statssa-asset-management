<?php

namespace App\Http\Controllers\Assets;

use App\Events\CheckoutableCheckedIn;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkReturnRequest;
use App\Models\Accessory;
use App\Models\AccessoryCheckout;
use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\Location;
use App\Models\Project;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

class BulkReturnController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizeWorkspace();
        $prior = $request->filled('batch') ? $this->result((int) $request->query('batch')) : null;
        $selected = is_array(old('selected_assets')) ? old('selected_assets') : [];
        $config = [
            'labels' => trans('bulk_checkin'), 'conditions' => $this->conditions(),
            'conditionRequired' => true, 'conditionHint' => trans('bulk_checkin.condition_hint'),
            'locations' => Location::orderBy('name')->get(['id', 'name', 'parent_id'])->toArray(),
            'officeId' => Location::find(auth()->user()->location_id)?->id,
            'csrf' => csrf_token(), 'scan' => route('hardware.bulkreturn.scan'),
            'person' => route('hardware.bulkreturn.person'), 'finalize' => route('hardware.bulkreturn.finalize'),
            'retryReceipt' => url('hardware/bulkcheckin/receipts/__ID__/retry'),
            'preselected' => Asset::whereIn('id', $selected)->get()->filter(fn ($asset) => Gate::allows('checkin', $asset))->pluck('asset_tag')->values(),
            'priorResult' => $prior,
        ];

        return view('hardware.bulk-return', compact('config'));
    }

    public function scan(BulkReturnRequest $request): JsonResponse
    {
        $asset = Asset::where('asset_tag', trim($request->validated('tag')))->first();
        abort_unless($asset && Gate::allows('checkin', $asset), 404, trans('bulk_checkin.not_found'));
        abort_unless($asset->assigned_type === User::class && $asset->assigned_to, 422, trans('bulk_checkin.not_person'));

        return response()->json(['item' => $this->describe('asset', $asset->id)]);
    }

    public function person(BulkReturnRequest $request): JsonResponse
    {
        $this->authorize('view', User::class);
        $identifier = trim($request->validated('identifier'));
        $people = User::withTrashed()->where(function ($q) use ($identifier) {
            $q->where('username', $identifier)->orWhere('employee_num', $identifier)->orWhere('email', $identifier);
        })->limit(2)->get();
        abort_unless($people->count() === 1, 422, trans('bulk_checkin.person_not_found'));
        $user = $people->first();
        $items = [];
        if (Gate::allows('checkin', Asset::class)) {
            foreach (Asset::where('assigned_type', User::class)->where('assigned_to', $user->id)->get() as $asset) {
                if (Gate::allows('checkin', $asset)) {
                    $items[] = $this->describe('asset', $asset->id);
                }
            }
        }
        if (Gate::allows('checkin', Accessory::class)) {
            $ids = Accessory::query()->pluck('id');
            foreach (AccessoryCheckout::whereIn('accessory_id', $ids)->where('assigned_type', User::class)->where('assigned_to', $user->id)->get() as $row) {
                $items[] = $this->describe('accessory', $row->id);
            }
            foreach (DB::table('project_accessory_holdings')->whereIn('accessory_id', $ids)->whereIn('holder_type', ['user', 'person'])->where('holder_id', $user->id)->whereColumn('qty', '>', 'qty_returned')->get() as $row) {
                if (Project::find($row->project_id)) {
                    $items[] = $this->describe('project_accessory', $row->id);
                }
            }
        }
        if (Gate::allows('checkin', License::class)) {
            foreach (LicenseSeat::whereIn('license_id', License::query()->pluck('id'))->where('assigned_to', $user->id)->whereNull('asset_id')->get() as $row) {
                $items[] = $this->describe('license', $row->id);
            }
        }

        return response()->json(['items' => $items]);
    }

    private function row(string $type, int $id, bool $lock = false): object
    {
        $query = match ($type) {
            'asset' => Asset::query(),
            'accessory' => AccessoryCheckout::query(),
            'license' => LicenseSeat::query(),
            'project_accessory' => DB::table('project_accessory_holdings'),
        };
        $row = ($lock ? $query->lockForUpdate() : $query)->find($id);
        abort_unless($row, 404, trans('bulk_checkin.not_found'));
        $product = match ($type) {
            'asset' => $row,
            'accessory', 'project_accessory' => Accessory::find($row->accessory_id),
            'license' => License::find($row->license_id),
        };
        abort_unless($product && Gate::allows('checkin', $product), 403, trans('bulk_checkin.not_found'));
        if ($type === 'project_accessory') {
            abort_unless(Project::find($row->project_id) && in_array($row->holder_type, ['user', 'person']), 422, trans('bulk_checkin.project_evidence'));
        } elseif ($type === 'license') {
            abort_unless($row->assigned_to && ! $row->asset_id, 422, trans('bulk_checkin.changed'));
        } else {
            abort_unless($row->assigned_type === User::class && $row->assigned_to, 422, trans('bulk_checkin.not_person'));
        }

        return $row;
    }

    private function describe(string $type, int $id): array
    {
        $row = $this->row($type, $id);
        $uid = $type === 'project_accessory' ? $row->holder_id : $row->assigned_to;
        $user = User::withTrashed()->findOrFail($uid);
        $project = $type === 'asset' ? DB::table('project_asset')->where('asset_id', $id)->first() : null;
        $reserved = $project ? Project::find($project->project_id) : null;
        $projectStatus = $reserved ? Statuslabel::find($reserved->reservation_status_id) : null;
        if ($reserved && ! $projectStatus) {
            $projectStatus = Statuslabel::where('name', 'Reserved - Project')->where('archived', 0)->first();
        }
        $name = match ($type) {
            'asset' => $row->asset_tag.' · '.($row->name ?: $row->model?->name),
            'accessory', 'project_accessory' => Accessory::findOrFail($row->accessory_id)->name,
            'license' => License::findOrFail($row->license_id)->name,
        };
        $raw = $type === 'project_accessory' ? (array) $row : $row->getAttributes();
        $token = hash_hmac('sha256', json_encode([$type, $raw, $project, $projectStatus?->id], JSON_THROW_ON_ERROR), config('app.key'));

        return [
            'type' => $type, 'id' => $id, 'user_id' => (int) $uid, 'name' => $name,
            'person' => $user->display_name ?: trim($user->first_name.' '.$user->last_name),
            'product_id' => $row->accessory_id ?? null, 'token' => $token,
            'issued_at' => $row->last_checkout ?? $row->checked_out_on ?? $row->created_at,
            'due_at' => $row->expected_checkin ?? $row->expected_return_on ?? null,
            'statuses' => $this->statuses()->toArray(), 'project_owned' => (bool) $project,
            'project_return_status' => $projectStatus?->name,
            'project_status_id' => $projectStatus?->id,
            'project_name' => $type === 'project_accessory' ? Project::find($row->project_id)?->name : null,
            'quantity_available' => $type === 'project_accessory' ? $row->qty - $row->qty_returned : 1,
            'return_qty' => 0,
        ];
    }

    private function statuses(): \Illuminate\Support\Collection
    {
        return Statuslabel::where('archived', 0)->whereIn('name', ['Available', 'Awaiting Inspection', 'Unavailable - Damaged'])->get(['id', 'name']);
    }

    public function finalize(BulkReturnRequest $request): JsonResponse
    {
        $data = $request->validated();
        $office = Location::findOrFail($data['office_id']);
        $keys = array_map(fn ($item) => $item['type'].':'.$item['id'], $data['items']);
        if (count($keys) !== count(array_unique($keys))) {
            abort(422, trans('bulk_checkin.duplicate'));
        }
        $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        $batchId = DB::transaction(function () use ($data, $hash, $office) {
            DB::table('users')->where('id', auth()->id())->lockForUpdate()->first();
            $existing = DB::table('bulk_checkin_batches')->where('actor_id', auth()->id())->where('request_key', $data['idempotency_key'])->lockForUpdate()->first();
            if ($existing) {
                abort_unless(hash_equals($existing->payload_hash, $hash), 422, trans('bulk_checkin.key_conflict'));

                return $existing->id;
            }
            $batchId = DB::table('bulk_checkin_batches')->insertGetId([
                'actor_id' => auth()->id(), 'request_key' => $data['idempotency_key'], 'payload_hash' => $hash,
                'office_id' => $office->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $outcomes = [];
            $receipts = [];
            $events = [];
            foreach ($data['items'] as $item) {
                try {
                    [$detail, $event] = DB::transaction(fn () => $this->returnItem($item, $office));
                    $receipts[$item['user_id']][] = $detail;
                    $events[] = $event;
                    $outcomes[] = ['type' => $item['type'], 'id' => $item['id'], 'ok' => true];
                } catch (\Symfony\Component\HttpKernel\Exception\HttpException|ValidationException|\Illuminate\Database\Eloquent\ModelNotFoundException $error) {
                    $outcomes[] = ['type' => $item['type'], 'id' => $item['id'], 'ok' => false, 'message' => $error instanceof ValidationException ? implode(' ', $error->validator->errors()->all()) : (($error instanceof \Symfony\Component\HttpKernel\Exception\HttpException && $error->getStatusCode() === 422 && $error->getMessage()) ? $error->getMessage() : trans('bulk_checkin.changed'))];
                }
            }
            foreach ($receipts as $uid => $details) {
                $user = User::withTrashed()->findOrFail($uid);
                DB::table('bulk_checkin_receipts')->insert([
                    'batch_id' => $batchId, 'user_id' => $uid,
                    'details' => json_encode(['person' => $user->display_name ?: trim($user->first_name.' '.$user->last_name), 'official' => auth()->user()->display_name ?: auth()->user()->first_name, 'received_at' => now()->toIso8601String(), 'items' => $details], JSON_THROW_ON_ERROR),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            DB::table('bulk_checkin_batches')->where('id', $batchId)->update(['result' => json_encode($outcomes, JSON_THROW_ON_ERROR), 'completed_at' => now()]);
            foreach ($events as $event) {
                event($event);
            }

            return $batchId;
        });
        foreach (DB::table('bulk_checkin_receipts')->where('batch_id', $batchId)->where('delivery_status', 'pending')->pluck('id') as $id) {
            $this->deliver((int) $id);
        }

        return response()->json($this->result($batchId));
    }

    private function returnItem(array $item, Location $office): array
    {
        $row = $this->row($item['type'], $item['id'], true);
        $current = $this->describe($item['type'], $item['id']);
        abort_unless(hash_equals($current['token'], $item['token']) && $current['user_id'] === $item['user_id'], 422);
        abort_unless($item['type'] === 'project_accessory' || $item['qty'] === 1, 422);
        $room = ! empty($item['room_id']) ? Location::findOrFail($item['room_id']) : null;
        if ($room) {
            $ancestor = $room;
            $seen = [];
            while ($ancestor->parent_id && ! in_array($ancestor->id, $seen)) {
                $seen[] = $ancestor->id;
                $ancestor = Location::findOrFail($ancestor->parent_id);
                if ($ancestor->id === $office->id) {
                    break;
                }
            }
            abort_unless($room->id !== $office->id && $ancestor->id === $office->id, 422, trans('bulk_checkin.room_invalid'));
        }
        $condition = $item['condition'] ?? null;
        $note = trim($item['note'] ?? '');
        if (in_array($item['type'], ['asset', 'project_accessory'])) {
            abort_unless($condition && (in_array($condition, ['good', 'fair']) || $note !== ''), 422, trans('bulk_checkin.condition_hint'));
        }
        $user = User::withTrashed()->findOrFail($item['user_id']);
        $original = $item['type'] === 'project_accessory' ? [] : $row->getRawOriginal();
        $status = null;
        if ($item['type'] === 'asset') {
            $status = $current['project_owned'] ? Statuslabel::find($current['project_status_id']) : $this->statuses()->firstWhere('id', $item['status_id'] ?? null);
            abort_unless($status && ! $status->archived, 422, trans('bulk_checkin.status_invalid'));
            $row->assigned_to = null;
            $row->assigned_type = null;
            $row->expected_checkin = null;
            $row->accepted = null;
            $row->status_id = $status->id;
            $row->rtd_location_id = $office->id;
            $row->location_id = $room?->id ?? $office->id;
            $row->last_checkin = now();
            if (array_key_exists('condition', $original)) {
                $row->condition = $condition;
            }
            abort_unless($row->save(), 422);
            CheckoutAcceptance::pending()->where('checkoutable_type', Asset::class)->where('checkoutable_id', $row->id)->get()->each->delete();
            $event = new CheckoutableCheckedIn($row, $user, auth()->user(), trim('Condition: '.$condition.'. '.$note), null, $original);
        } elseif ($item['type'] === 'accessory') {
            $product = Accessory::findOrFail($row->accessory_id);
            $row->delete();
            $event = new CheckoutableCheckedIn($product, $user, auth()->user(), $note);
        } elseif ($item['type'] === 'license') {
            $license = License::findOrFail($row->license_id);
            $row->assigned_to = null;
            $row->notes = $note;
            if (! $license->reassignable) {
                $row->unreassignable_seat = true;
            }
            abort_unless($row->save(), 422);
            $event = new CheckoutableCheckedIn($row, $user, auth()->user(), $note);
        } else {
            abort_unless($item['qty'] <= $current['quantity_available'], 422);
            $allocation = DB::table('project_accessory_allocations')->where('project_id', $row->project_id)->where('accessory_id', $row->accessory_id)->lockForUpdate()->first();
            abort_unless($allocation, 422, trans('bulk_checkin.project_evidence'));
            DB::table('project_accessory_holdings')->where('id', $row->id)->increment('qty_returned', $item['qty'], ['updated_at' => now()]);
            $event = new CheckoutableCheckedIn(Accessory::findOrFail($row->accessory_id), $user, auth()->user(), $note);
        }

        return [[
            'name' => $current['name'], 'type' => $item['type'], 'id' => $item['id'], 'quantity' => $item['qty'],
            'office' => $office->name, 'room' => $room?->name, 'status' => $status?->name,
            'condition' => collect($this->conditions())->firstWhere('id', $condition)['name'] ?? null, 'note' => $note,
        ], $event];
    }

    public function retry(int $receipt): JsonResponse
    {
        $this->authorizeWorkspace();
        $row = DB::table('bulk_checkin_receipts')->find($receipt);
        abort_unless($row, 404);
        $this->result($row->batch_id);
        $this->deliver($receipt);

        return response()->json($this->result($row->batch_id));
    }

    private function deliver(int $id): void
    {
        DB::transaction(function () use ($id) {
            $receipt = DB::table('bulk_checkin_receipts')->where('id', $id)->lockForUpdate()->first();
            if (in_array($receipt->delivery_status, ['sent', 'recorded'])) {
                return;
            }
            $user = User::withTrashed()->find($receipt->user_id);
            $status = 'missing_email';
            if (config('demo.no_email')) {
                $status = 'recorded';
            } elseif ($user && filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
                $details = json_decode($receipt->details, true, 512, JSON_THROW_ON_ERROR);
                $lines = [$details['person'], trans('bulk_checkin.receipt_notice')];
                foreach ($details['items'] as $item) {
                    $lines[] = $item['quantity'].' x '.$item['name'].' | '.implode(' | ', array_filter([$item['office'], $item['room'], $item['status'], $item['condition'], $item['note']]));
                }
                try {
                    Mail::raw(implode("\n", $lines), fn ($mail) => $mail->to($user->email)->subject(trans('bulk_checkin.receipt_subject')));
                    $status = in_array(config('mail.default'), ['log', 'array']) ? 'recorded' : 'sent';
                } catch (Throwable $error) {
                    report($error);
                    $status = 'failed';
                }
            }
            DB::table('bulk_checkin_receipts')->where('id', $id)->update(['delivery_status' => $status, 'sent_at' => in_array($status, ['sent', 'recorded']) ? now() : null, 'updated_at' => now()]);
        });
    }

    private function result(int $id): array
    {
        $batch = DB::table('bulk_checkin_batches')->where('id', $id)->where('actor_id', auth()->id())->first();
        abort_unless($batch, 404);
        $items = json_decode($batch->result ?? '[]', true, 512, JSON_THROW_ON_ERROR);
        $receipts = DB::table('bulk_checkin_receipts')->where('batch_id', $id)->get()->map(fn ($row) => [
            'id' => $row->id, 'details' => json_decode($row->details, true, 512, JSON_THROW_ON_ERROR), 'delivery_status' => $row->delivery_status,
        ])->all();

        return ['batch_id' => $id, 'items' => $items, 'succeeded' => count(array_filter($items, fn ($item) => $item['ok'])), 'receipts' => $receipts];
    }

    private function conditions(): array
    {
        return collect(['good', 'fair', 'damaged', 'faulty', 'missing_parts'])->map(fn ($id) => ['id' => $id, 'name' => trans('bulk_checkin.condition_'.$id)])->all();
    }

    private function authorizeWorkspace(): void
    {
        abort_unless(Gate::allows('checkin', Asset::class) || Gate::allows('checkin', Accessory::class) || Gate::allows('checkin', License::class), 403);
    }
}
