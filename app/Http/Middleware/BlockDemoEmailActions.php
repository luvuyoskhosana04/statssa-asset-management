<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BlockDemoEmailActions
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('demo.no_email') && $request->routeIs(
            'password.email', 'api.settings.mailtest', 'setup.mailtest',
            'profile.email_assets', 'users.email', 'users.acceptance_reminder', 'api.users.email_assets'
        )) {
            if ($request->expectsJson()) {
                return response()->json(['message' => trans('demo.email_disabled')], 409);
            }

            return redirect()->back()->with('warning', trans('demo.email_disabled'));
        }

        return $next($request);
    }
}
