<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\TimesheetStatuses\ImportTimesheetStatusRequest;
use App\Http\Requests\TimesheetStatuses\StoreTimesheetStatusRequest;
use App\Http\Requests\TimesheetStatuses\UpdateTimesheetStatusRequest;
use App\Models\TimesheetStatus;
use App\Services\TimesheetStatuses\ManagementService;
use App\Services\TimesheetStatuses\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TimesheetStatusController extends Controller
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
     * Passes paginated timesheet statuses to the TimesheetStatuses/Index Inertia page.
     *
     * Authorises via the 'viewAny' policy before returning data.
     */
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('viewAny', TimesheetStatus::class);

        $data = $this->query->getPaginated(
            $request->user(),
            $request->only([
                'search',
                'sort_by',
                'sort_direction',
                'trashed',
                'per_page',
            ])
        );

        return Inertia::render('TimesheetStatuses/Index', $data);
    }

    /**
     * Show the form for creating a new resource.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): InertiaResponse
    {
        $this->authorize('create', TimesheetStatus::class);

        $data = $this->query->getFormData();

        return Inertia::render('TimesheetStatuses/Create', $data);
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation is handled upstream by StoreTimesheetStatusRequest, which also
     * implicitly authorises the operation via its authorize() method.
     */
    public function store(
        StoreTimesheetStatusRequest $request
    ): JsonResponse|RedirectResponse {
        $timesheetStatus = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($timesheetStatus, 201);
        }

        return redirect()->route('timesheet-statuses.show', $timesheetStatus->id);
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering, and tells the page
     * whether the user may edit or delete this record.
     */
    public function show(
        TimesheetStatus $timesheetStatus,
        Request $request
    ): InertiaResponse {
        $this->authorize('view', $timesheetStatus);

        $data = $this->query->getById(
            $request->user(),
            $timesheetStatus
        );

        return Inertia::render('TimesheetStatuses/Show', array_merge($data, [
            'canEdit' => $request->user()->can('update', $timesheetStatus),
            'canDelete' => $request->user()->can('delete', $timesheetStatus),
        ]));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        TimesheetStatus $timesheetStatus,
        Request $request
    ): InertiaResponse {
        $this->authorize('update', $timesheetStatus);

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $timesheetStatus
            ),
            $this->query->getFormData()
        );

        return Inertia::render('TimesheetStatuses/Edit', $data);
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation is handled upstream by UpdateTimesheetStatusRequest, which also
     * implicitly authorises the operation via its authorize() method.
     */
    public function update(
        UpdateTimesheetStatusRequest $request,
        TimesheetStatus $timesheetStatus
    ): JsonResponse|RedirectResponse {
        $timesheetStatus = $this->management->update(
            $request,
            $timesheetStatus
        );

        if ($request->wantsJson()) {
            return response()->json($timesheetStatus);
        }

        return redirect()->route('timesheet-statuses.show', $timesheetStatus->id);
    }

    /**
     * Remove the specified resource from storage.
     *
     * Authorises via the 'delete' policy before proceeding. System statuses
     * are rejected by the policy.
     */
    public function destroy(
        Request $request,
        TimesheetStatus $timesheetStatus
    ): JsonResponse|RedirectResponse {
        $this->authorize('delete', $timesheetStatus);

        $this->management->destroy(
            $timesheetStatus,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()->route('timesheet-statuses.index');
    }

    /**
     * Restore a soft-deleted timesheet status.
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
        $timesheetStatus = TimesheetStatus::onlyTrashed()->findOrFail($id);

        $this->authorize('restore', $timesheetStatus);

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()->route('timesheet-statuses.index');
    }

    /**
     * Permanently delete a soft-deleted timesheet status.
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
        $timesheetStatus = TimesheetStatus::onlyTrashed()->findOrFail($id);

        $this->authorize('forceDelete', $timesheetStatus);

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()->route('timesheet-statuses.index');
    }

    /**
     * Bulk soft-delete multiple timesheet statuses.
     *
     * Authorises each timesheet status individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize('bulkDelete', TimesheetStatus::class);

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (TimesheetStatus $timesheetStatus) => $this->authorize('delete', $timesheetStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()->route('timesheet-statuses.index');
    }

    /**
     * Bulk restore multiple soft-deleted timesheet statuses.
     *
     * Authorises each timesheet status individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize('bulkRestore', TimesheetStatus::class);

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (TimesheetStatus $timesheetStatus) => $this->authorize('restore', $timesheetStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()->route('timesheet-statuses.index');
    }

    /**
     * Import timesheet statuses from an uploaded CSV file.
     *
     * Authorisation is handled by ImportTimesheetStatusRequest::authorize().
     */
    public function import(ImportTimesheetStatusRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('timesheet-statuses.index')
            ->with('import_result', $result);
    }

    /**
     * Export timesheet statuses matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): StreamedResponse
    {
        $this->authorize('export', TimesheetStatus::class);

        return $this->management->export(
            $request->only(['search', 'trashed'])
        );
    }

    /**
     * Parse and validate an uploaded CSV, returning a per-row preview
     * without persisting anything.
     *
     * Authorisation is handled by ImportTimesheetStatusRequest::authorize().
     */
    public function importPreview(ImportTimesheetStatusRequest $request): JsonResponse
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
        $this->authorize('import', TimesheetStatus::class);

        $request->validate(['token' => ['required', 'uuid']]);

        return response()->json($this->management->importer()->commit($request->input('token'), $request->user()->id));
    }
}
