<?php

namespace App\Http\Controllers;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\Company;
use App\Models\LicenseSeat;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DemoAcceptanceController extends Controller
{
    public function index(): View
    {
        abort_unless(config('demo.no_email'), 404);
        $this->authorize('admin');
        $acceptances = CheckoutAcceptance::with(['checkoutable', 'assignedTo'])->pending()->orderByDesc('id')->paginate(20);

        return view('demo.acceptances', compact('acceptances'));
    }

    public function respond(Request $request, int $acceptance): RedirectResponse
    {
        abort_unless(config('demo.no_email'), 404);
        $this->authorize('admin');
        $input = $request->validate(['response' => 'required|in:accepted,declined']);
        DB::transaction(function () use ($acceptance, $input, $request): void {
            $record = CheckoutAcceptance::whereKey($acceptance)->lockForUpdate()->firstOrFail();
            abort_unless($record->isPending(), 409);
            $item = $record->checkoutable;
            abort_unless($item && $record->assignedTo && Company::isCurrentUserHasAccess($item), 403);
            Gate::authorize('checkout', $item instanceof LicenseSeat ? $item->license : $item);
            if ($item instanceof Asset || $item instanceof LicenseSeat) {
                $item = $item->newQuery()->whereKey($item->id)->lockForUpdate()->firstOrFail();
                abort_unless((int) $item->assigned_to === (int) $record->assigned_to_id, 409, trans('demo.changed'));
                if ($item instanceof Asset) {
                    abort_unless($item->assigned_type === User::class, 409, trans('demo.changed'));
                }
            } elseif ($item instanceof Accessory) {
                abort_unless(DB::table('accessories_checkout')->where('accessory_id', $item->id)
                    ->where('assigned_to', $record->assigned_to_id)->where('assigned_type', User::class)->exists(), 409, trans('demo.changed'));
            } else {
                abort(422, trans('demo.changed'));
            }
            $note = trans('demo.record_note', ['response' => $input['response'], 'actor' => $request->user()->display_name.' (#'.$request->user()->id.')']);
            if ($input['response'] === 'accepted') {
                $record->accept('', null, null, $note);
            } else {
                $record->decline('', $note);
            }
        });

        return redirect()->route('demo.acceptances')->with('success', trans('demo.response_saved'));
    }
}
