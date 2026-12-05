<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Timesheets\ImportTimesheetRequest;
use App\Http\Requests\Timesheets\RejectTimesheetRequest;
use App\Http\Requests\Timesheets\SaveTimesheetWeekRequest;
use App\Http\Requests\Timesheets\StoreTimesheetRequest;
use App\Http\Requests\Timesheets\UpdateTimesheetRequest;
use App\Models\Timesheet;
use App\Services\Timesheets\ManagementService;
use App\Services\Timesheets\QueryService;
use App\Services\Timesheets\WeekBuilderService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TimesheetController extends Controller
{
    use AuthorizesRequests;

    /**
     * Inject the required services into the controller.
     */
    public function __construct(
        private readonly QueryService $query,
        private readonly ManagementService $management,
    ) {}

    /**
     * Display a listing of the resource.
     *
     * Passes paginated timesheets to the Timesheets/Index Inertia page. A user
     * without 'view any timesheet' only receives their own timesheets.
     *
     * Authorises via the 'viewAny' policy before returning data.
     */
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('viewAny', Timesheet::class);

        $data = $this->query->getPaginated(
            $request->user(),
            $request->only([
                'search',
                'status_id',
                'user_id',
                'week_from',
                'week_to',
                'sort_by',
                'sort_direction',
                'trashed',
                'per_page',
            ])
        );

        return Inertia::render('Timesheets/Index', $data);
    }

    /**
     * Show the form for creating a new resource.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): InertiaResponse
    {
        $this->authorize('create', Timesheet::class);

        $data = $this->query->getFormData();

        return Inertia::render('Timesheets/Create', $data);
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation is handled upstream by StoreTimesheetRequest, which also
     * implicitly authorises the operation via its authorize() method. The
     * timesheet always belongs to the authenticated user.
     */
    public function store(
        StoreTimesheetRequest $request
    ): JsonResponse|RedirectResponse {
        $timesheet = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($timesheet, 201);
        }

        return redirect()->route('timesheets.show', $timesheet->id);
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        Timesheet $timesheet,
        Request $request
    ): InertiaResponse {
        $this->authorize('view', $timesheet);

        $data = array_merge(
            $this->query->getById($request->user(), $timesheet),
            $this->query->getReviewData($request->user(), $timesheet),
        );

        return Inertia::render('Timesheets/Show', $data);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * Authorises via the 'update' policy before rendering. Only the owner can
     * edit, and only while the status allows it.
     */
    public function edit(
        Timesheet $timesheet,
        Request $request
    ): InertiaResponse {
        $this->authorize('update', $timesheet);

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $timesheet
            ),
            $this->query->getFormData()
        );

        return Inertia::render('Timesheets/Edit', $data);
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation is handled upstream by UpdateTimesheetRequest, which also
     * implicitly authorises the operation via its authorize() method.
     */
    public function update(
        UpdateTimesheetRequest $request,
        Timesheet $timesheet
    ): JsonResponse|RedirectResponse {
        $timesheet = $this->management->update(
            $request,
            $timesheet
        );

        if ($request->wantsJson()) {
            return response()->json($timesheet);
        }

        return redirect()->route('timesheets.show', $timesheet->id);
    }

    /**
     * Remove the specified resource from storage.
     *
     * Authorises via the 'delete' policy before proceeding. Only the owner
     * can delete, and only while the status allows it.
     */
    public function destroy(
        Request $request,
        Timesheet $timesheet
    ): JsonResponse|RedirectResponse {
        $this->authorize('delete', $timesheet);

        $this->management->destroy(
            $timesheet,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()->route('timesheets.index');
    }

    /**
     * Restore a soft-deleted timesheet.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     *
     * Authorises via the 'restore' policy before proceeding.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $timesheet = Timesheet::onlyTrashed()->findOrFail($id);

        $this->authorize('restore', $timesheet);

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()->route('timesheets.index');
    }

    /**
     * Permanently delete a soft-deleted timesheet.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     *
     * Authorises via the 'forceDelete' policy before proceeding.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $timesheet = Timesheet::onlyTrashed()->findOrFail($id);

        $this->authorize('forceDelete', $timesheet);

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()->route('timesheets.index');
    }

    /**
     * Bulk soft-delete multiple timesheets.
     *
     * Authorises each timesheet individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize('bulkDelete', Timesheet::class);

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Timesheet $timesheet) => $this->authorize('delete', $timesheet)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()->route('timesheets.index');
    }

    /**
     * Bulk restore multiple soft-deleted timesheets.
     *
     * Authorises each timesheet individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize('bulkRestore', Timesheet::class);

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Timesheet $timesheet) => $this->authorize('restore', $timesheet)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()->route('timesheets.index');
    }

    /**
     * Import timesheets from an uploaded CSV file.
     *
     * Authorisation is handled by ImportTimesheetRequest::authorize().
     */
    public function import(ImportTimesheetRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('timesheets.index')
            ->with('import_result', $result);
    }

    /**
     * Export the timesheets the user can see as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): StreamedResponse
    {
        $this->authorize('export', Timesheet::class);

        return $this->management->export(
            $request->user(),
            $request->only(['search', 'trashed'])
        );
    }

    /**
     * Parse and validate an uploaded CSV, returning a per-row preview
     * without persisting anything.
     *
     * Authorisation is handled by ImportTimesheetRequest::authorize().
     */
    public function importPreview(ImportTimesheetRequest $request): JsonResponse
    {
        $importer = $this->management->importer();
        $token = $importer->storeUpload($request->file('file'), $request->user()->id);

        return response()->json(['token' => $token, ...$importer->preview($token, $request->user()->id)]);
    }

    /**
     * Commit a previously previewed import, persisting valid rows only.
     *
     * Authorises via the 'import' policy before proceeding.
     */
    public function importCommit(Request $request): JsonResponse
    {
        $this->authorize('import', Timesheet::class);

        $request->validate(['token' => ['required', 'uuid']]);

        return response()->json($this->management->importer()->commit($request->input('token'), $request->user()->id));
    }

    /**
     * Display the authenticated user's weekly grid.
     *
     * Only ever shows the user's own week.
     */
    public function week(
        Request $request,
        WeekBuilderService $weekBuilder,
        ?string $date = null
    ): InertiaResponse {
        $this->authorize('viewAny', Timesheet::class);

        return Inertia::render('Timesheets/Week', $this->query->getWeek(
            $request->user(),
            $weekBuilder->weekStart($date)
        ));
    }

    /**
     * Save the authenticated user's weekly grid.
     *
     * Authorisation is handled by SaveTimesheetWeekRequest::authorize().
     */
    public function saveWeek(
        SaveTimesheetWeekRequest $request,
        WeekBuilderService $weekBuilder,
        string $date
    ): JsonResponse|RedirectResponse {
        $weekStart = $weekBuilder->weekStart($date);
        $timesheet = $this->management->saveWeek($request, $weekStart);

        if ($request->wantsJson()) {
            return response()->json(['id' => $timesheet->id, 'total_minutes' => $timesheet->total_minutes]);
        }

        return redirect()->route('timesheets.week', $weekStart->toDateString());
    }

    /**
     * Submit a timesheet for approval.
     *
     * Authorises via the 'submit' policy before proceeding.
     */
    public function submit(Request $request, Timesheet $timesheet): JsonResponse|RedirectResponse
    {
        $this->authorize('submit', $timesheet);

        $this->management->submit($timesheet, $request->user());

        if ($request->wantsJson()) {
            return response()->json(['id' => $timesheet->id]);
        }

        return back();
    }

    /**
     * Approve a submitted timesheet.
     *
     * Authorises via the 'approve' policy before proceeding.
     */
    public function approve(Request $request, Timesheet $timesheet): JsonResponse|RedirectResponse
    {
        $this->authorize('approve', $timesheet);

        $this->management->approve($timesheet, $request->user());

        if ($request->wantsJson()) {
            return response()->json(['id' => $timesheet->id]);
        }

        return back();
    }

    /**
     * Reject a submitted timesheet.
     *
     * Authorisation is handled by RejectTimesheetRequest::authorize().
     */
    public function reject(RejectTimesheetRequest $request, Timesheet $timesheet): JsonResponse|RedirectResponse
    {
        $this->management->reject($request, $timesheet);

        if ($request->wantsJson()) {
            return response()->json(['id' => $timesheet->id]);
        }

        return back();
    }
}
