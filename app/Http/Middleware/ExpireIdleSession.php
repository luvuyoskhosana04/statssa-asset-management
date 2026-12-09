<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Laravel\Passport\Passport;
use Symfony\Component\HttpFoundation\Response;

class ExpireIdleSession
{
    public const LAST_ACTIVITY = 'last_browser_activity_at';

    public function handle(Request $request, Closure $next): Response
    {
        $timeout = config('session.idle_timeout');

        if ($timeout <= 0 || ! Auth::guard('web')->check()) {
            return $next($request);
        }

        $now = now()->timestamp;
        $lastActivity = $request->session()->get(self::LAST_ACTIVITY, $now);

        if ($now - $lastActivity >= $timeout) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            Cookie::queue(Cookie::forget(Passport::cookie()));

            return $request->expectsJson()
                ? response()->json(['message' => trans('auth/session-timeout.expired_title')], 401)
                : redirect()->route('login', ['expired' => 1]);
        }

        if (! $request->session()->has(self::LAST_ACTIVITY) ||
            ($request->isMethod('GET') && ! $request->ajax() && $request->acceptsHtml() && ! $request->expectsJson())) {
            $request->session()->put(self::LAST_ACTIVITY, $now);
        }

        return $next($request);
    }
}
