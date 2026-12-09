<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ExpireIdleSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SessionActivityController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $now = now()->timestamp;

        if ($request->boolean('renew')) {
            $request->session()->put(ExpireIdleSession::LAST_ACTIVITY, $now);
        }

        $lastActivity = $request->session()->get(ExpireIdleSession::LAST_ACTIVITY, $now);

        return response()->json([
            'secondsRemaining' => max(0, config('session.idle_timeout') - ($now - $lastActivity)),
        ]);
    }
}
