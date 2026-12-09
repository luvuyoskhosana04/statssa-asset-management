<?php

namespace App\Http\Controllers;

use App\Actions\Dashboard\BuildLiveDashboardAction;
use App\Helpers\Helper;
use App\Models\Asset;
use App\Support\LowStock;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Session;

/**
 * This controller handles all actions related to the Admin Dashboard
 * for the Snipe-IT Asset Management application.
 *
 * @author A. Gianotto <snipe@snipe.net>
 *
 * @version v1.0
 */
class DashboardController extends Controller
{
    /**
     * Check authorization and display the dashboard, otherwise display
     * the user's checked-out assets.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since [v1.0]
     */
    public function index(): View|RedirectResponse
    {
        if (! Gate::allows('canViewUsersAndCheckoutables')) {
            Session::reflash();

            return Helper::safeIntended('account/view-assets');
        }

        if ((! file_exists(storage_path().'/oauth-private.key')) || (! file_exists(storage_path().'/oauth-public.key'))) {
            Artisan::call('migrate', ['--force' => true]);
            Artisan::call('passport:install', ['--no-interaction' => true]);
        }

        $host = ['localhost', '127.0.0.1', '::1'];
        $localReference = in_array(request()->getHost(), $host, true)
            && in_array(parse_url(config('app.url'), PHP_URL_HOST), $host, true)
            && Gate::allows('view', Asset::class);
        $reference = $localReference && request()->query('design') === 'reference';
        $tab = request()->query('tab');
        $tab = in_array($tab, ['overview', 'utilisation', 'distribution', 'lifecycle'], true) ? $tab : 'overview';
        $liveDashboard = ! $reference && request()->query('design') !== 'classic' && Gate::allows('view', Asset::class)
            ? BuildLiveDashboardAction::run($tab) : null;

        return view('dashboard', compact('localReference', 'reference', 'liveDashboard'));
    }

    public function lowStock(): View
    {
        abort_unless(LowStock::canView(), 403);

        return view('dashboard-low-stock');
    }
}
