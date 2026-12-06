<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Calendar\CalendarEventsRequest;
use App\Services\Tasks\FormatterService as TaskFormatterService;
use App\Services\Tasks\QueryService as TaskQueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

class CalendarController extends Controller
{
    use AuthorizesRequests;

    /**
     * Inject the required services into the controller.
     */
    public function __construct(
        protected readonly TaskQueryService $taskQuery,
        protected readonly TaskFormatterService $taskFormatter,
    ) {}

    /**
     * Display the calendar page.
     *
     * Authorises via the 'view calendar' permission before rendering.
     */
    public function index(): Response
    {
        $this->authorize('view calendar');

        return Inertia::render('Calendar/Index');
    }

    /**
     * Return the tasks that fall inside the requested date range as
     * calendar events.
     *
     * Validation is handled upstream by CalendarEventsRequest.
     */
    public function events(CalendarEventsRequest $request): JsonResponse
    {
        $this->authorize('view calendar');

        $tasks = $this->taskQuery->forDateRange(
            $request->validated('start'),
            $request->validated('end'),
        );

        return response()->json([
            'data' => $tasks->map(
                fn ($task) => $this->taskFormatter->formatForCalendar($task)
            ),
        ]);
    }
}
