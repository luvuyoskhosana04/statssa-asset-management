<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Support\OfficeFilter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OfficeFilterController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $this->authorize('view', Location::class);
        $office = $request->input('office');
        abort_unless(is_string($office) && ($office === 'all' || OfficeFilter::offices($request)->has($office)), 422);
        $request->session()->put(OfficeFilter::SESSION_KEY, [
            'user' => $request->user()->getAuthIdentifier(),
            'office' => $office,
        ]);

        $returnTo = $request->input('return_to');
        if (! is_string($returnTo) || ! str_starts_with($returnTo, '/') || str_starts_with($returnTo, '//')
            || str_contains($returnTo, chr(92)) || preg_match('/[[:cntrl:] ]/', $returnTo)) {
            return redirect()->route('home');
        }

        return redirect()->to($returnTo);
    }
}
