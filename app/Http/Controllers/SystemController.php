<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Systems\EnableMaintenanceModeRequest;
use App\Services\System\SystemManagementService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SystemController extends Controller
{
    use AuthorizesRequests;

    /**
     * Inject the required services into the controller.
     */
    public function __construct(
        protected readonly SystemManagementService $management,
    ) {}

    /**
     * Show the system maintenance page.
     *
     * Requires at least one of the 'clear cache', 'run maintenance' or
     * 'view logs' permissions. The page uses the 'permissions' prop to
     * decide which actions to offer.
     */
    public function index(Request $request): Response
    {
        abort_unless(
            Gate::any([
                'clear cache',
                'run maintenance',
                'view logs',
            ]),
            403
        );

        return Inertia::render(
            'System/Index',
            $this->pageProps()
        );
    }

    /**
     * Clear the application cache.
     *
     * Authorises via the 'clear cache' permission before proceeding.
     */
    public function clearCache(Request $request): RedirectResponse
    {
        $this->authorize('clear cache');

        $this->management->clearCache($request->user());

        return back()
            ->with(
                'success',
                'Application cache cleared.'
            );
    }

    /**
     * Enable maintenance mode.
     *
     * Validation is handled upstream by EnableMaintenanceModeRequest, and
     * the 'run maintenance' permission is checked here as well.
     *
     * Returns the page directly rather than redirecting. The very next
     * request from this browser would otherwise hit the 503 page before the
     * bypass link had a chance to render.
     */
    public function enableMaintenance(EnableMaintenanceModeRequest $request): Response
    {
        $this->authorize('run maintenance');

        $secret = $this->management->enableMaintenanceMode(
            $request->user(),
            $request->validated()
        );

        return Inertia::render(
            'System/Index',
            [
                ...$this->pageProps(),
                'maintenanceBypassUrl' => url("/{$secret}"),
            ]
        );
    }

    /**
     * Disable maintenance mode.
     *
     * Authorises via the 'run maintenance' permission before proceeding.
     */
    public function disableMaintenance(Request $request): RedirectResponse
    {
        $this->authorize('run maintenance');

        $this->management->disableMaintenanceMode($request->user());

        return back()
            ->with(
                'success',
                'Maintenance mode disabled.'
            );
    }

    /**
     * Build the shared props for the system page.
     *
     * @return array<string, mixed>
     */
    protected function pageProps(): array
    {
        return [
            'systemInfo' => $this->management->getSystemInfo(),
            'permissions' => [
                'can_clear_cache' => Gate::allows('clear cache'),
                'can_run_maintenance' => Gate::allows('run maintenance'),
                'can_view_logs' => Gate::allows('view logs'),
            ],
        ];
    }
}
