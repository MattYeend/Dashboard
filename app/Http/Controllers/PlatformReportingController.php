<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Log;
use App\Services\AuditLogService;
use App\Services\Platform\ReportingService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PlatformReportingController extends Controller
{
    /**
     * Inject the required services into the controller.
     */
    public function __construct(
        protected readonly ReportingService $reporting,
        protected readonly AuditLogService $auditLog,
    ) {}

    /**
     * Show the platform-level aggregated reporting view.
     *
     * Access is not authorised in this controller, so the route must sit
     * behind the platform-admin middleware. Every view is audit logged
     * against the authenticated user.
     */
    public function index(Request $request): Response
    {
        $metrics = $this->reporting->aggregate();

        $this->auditLog->record(
            Log::ACTION_VIEW_PLATFORM_REPORTING,
            $request->user(),
            null,
            [
                'before' => null,
                'after' => null,
            ],
        );

        return Inertia::render(
            'Platform/Reporting',
            [
                'metrics' => $metrics,
            ]
        );
    }
}
