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
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TimesheetStatusController extends Controller
{
    use AuthorizesRequests;

    /**
     * Inject the required services into the controller.
     */
    public function __construct(
        protected readonly ManagementService $management,
        protected readonly QueryService $query,
    ) {}

    /**
     * Display a listing of the resource.
     *
     * Authorises via the 'viewAny' policy before returning data.
     */
    public function index(Request $request): Response
    {
        $this->authorize(
            'viewAny',
            TimesheetStatus::class
        );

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

        return Inertia::render(
            'TimesheetStatuses/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new timesheet status.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            TimesheetStatus::class
        );

        return Inertia::render(
            'TimesheetStatuses/Create',
            $this->query->getFormData()
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreTimesheetStatusRequest.
     */
    public function store(StoreTimesheetStatusRequest $request): JsonResponse|RedirectResponse
    {
        $timesheetStatus = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($timesheetStatus, 201);
        }

        return redirect()
            ->route(
                'timesheet-statuses.show',
                $timesheetStatus->id
            )
            ->with(
                'success',
                'Timesheet status created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        TimesheetStatus $timesheetStatus,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $timesheetStatus
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $timesheetStatus
            ),
            [
                'canEdit' => $request->user()->can('update', $timesheetStatus),
                'canDelete' => $request->user()->can('delete', $timesheetStatus),
            ],
        );

        return Inertia::render(
            'TimesheetStatuses/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing timesheet status.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        TimesheetStatus $timesheetStatus,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $timesheetStatus
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $timesheetStatus
            ),
            $this->query->getFormData(),
        );

        return Inertia::render(
            'TimesheetStatuses/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateTimesheetStatusRequest.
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

        return redirect()
            ->route(
                'timesheet-statuses.show',
                $timesheetStatus->id
            )
            ->with(
                'success',
                'Timesheet status updated.'
            );
    }

    /**
     * Soft delete a timesheet status.
     *
     * Authorises via the 'delete' policy before proceeding.
     *
     * System statuses are refused by the policy.
     */
    public function destroy(
        Request $request,
        TimesheetStatus $timesheetStatus
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $timesheetStatus
        );

        $this->management->destroy(
            $timesheetStatus,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('timesheet-statuses.index')
            ->with(
                'success',
                'Timesheet status deleted.'
            );
    }

    /**
     * Restore a soft-deleted timesheet status.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $timesheetStatus = TimesheetStatus::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $timesheetStatus
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('timesheet-statuses.index')
            ->with(
                'success',
                'Timesheet status restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted timesheet status.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $timesheetStatus = TimesheetStatus::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $timesheetStatus
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('timesheet-statuses.index')
            ->with(
                'success',
                'Timesheet status permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple timesheet statuses.
     *
     * Authorises each timesheet status individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            TimesheetStatus::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (TimesheetStatus $timesheetStatus) => $this->authorize('delete', $timesheetStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('timesheet-statuses.index')
            ->with(
                'success',
                count($result['deleted']).' timesheet statuses deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted timesheet statuses.
     *
     * Authorises each timesheet status individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            TimesheetStatus::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (TimesheetStatus $timesheetStatus) => $this->authorize('restore', $timesheetStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('timesheet-statuses.index')
            ->with(
                'success',
                count($result['restored']).' timesheet statuses restored.'
            );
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
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export timesheet statuses matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): StreamedResponse
    {
        $this->authorize(
            'export',
            TimesheetStatus::class
        );

        return $this->management->export(
            $request->only([
                'search',
                'trashed',
            ])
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
        $token = $importer->storeUpload(
            $request->file('file'),
            $request->user()->id
        );

        return response()->json([
            'token' => $token,
            ...$importer->preview(
                $token,
                $request->user()->id
            ),
        ]);
    }

    /**
     * Commit a previously previewed import, persisting valid rows only.
     *
     * Authorises via the 'import' policy before proceeding.
     */
    public function importCommit(Request $request): JsonResponse
    {
        $this->authorize(
            'import',
            TimesheetStatus::class
        );

        $request->validate([
            'token' => [
                'required',
                'uuid',
            ],
        ]);

        try {
            $result = $this->management->importer()->commit(
                $request->input('token'),
                $request->user()->id
            );
        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()
            ->json($result);
    }
}
