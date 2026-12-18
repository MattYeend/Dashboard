<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\TimeEntries\ImportTimeEntryRequest;
use App\Http\Requests\TimeEntries\StoreTimeEntryRequest;
use App\Http\Requests\TimeEntries\TimeableOptionsRequest;
use App\Http\Requests\TimeEntries\UpdateTimeEntryRequest;
use App\Models\TimeEntry;
use App\Services\TimeEntries\ManagementService;
use App\Services\TimeEntries\QueryService;
use App\Services\TimeEntries\TimeableSearchService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TimeEntryController extends Controller
{
    use AuthorizesRequests;

    /**
     * Request keys passed to the list and the export as filters.
     *
     * @var array<int, string>
     */
    private const FILTER_KEYS = [
        'search',
        'user_id',
        'timesheet_id',
        'timeable_type',
        'timeable_id',
        'is_billable',
        'date_from',
        'date_to',
        'sort_by',
        'sort_direction',
        'trashed',
        'per_page',
    ];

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
     * Passes paginated time entries to the TimeEntries/Index Inertia page. A
     * user without 'view any time entry' only receives their own entries.
     *
     * Authorises via the 'viewAny' policy before returning data.
     */
    public function index(Request $request): Response
    {
        $this->authorize(
            'viewAny',
            TimeEntry::class
        );

        $data = $this->query->getPaginated(
            $request->user(),
            $this->filters($request)
        );

        return Inertia::render(
            'TimeEntries/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new time entry.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            TimeEntry::class
        );

        return Inertia::render(
            'TimeEntries/Create',
            $this->query->getFormData()
        );
    }

    /**
     * Store a newly created time entry.
     *
     * Validation and authorisation are handled upstream by
     * StoreTimeEntryRequest. The time entry always belongs to the
     * authenticated user.
     */
    public function store(StoreTimeEntryRequest $request): JsonResponse|RedirectResponse
    {
        $timeEntry = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json([
                'id' => $timeEntry->id,
            ], 201);
        }

        return redirect()
            ->route(
                'time-entries.show',
                $timeEntry->id
            )
            ->with(
                'success',
                'Time entry created.'
            );
    }

    /**
     * Display the specified time entry.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        TimeEntry $timeEntry,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $timeEntry
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $timeEntry
            ),
            ['canEdit' => $request->user()->can('update', $timeEntry)],
        );

        return Inertia::render(
            'TimeEntries/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing time entry.
     *
     * Authorises via the 'update' policy, so the form is not offered for an
     * entry whose timesheet is submitted or approved.
     */
    public function edit(
        TimeEntry $timeEntry,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $timeEntry
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $timeEntry
            ),
            $this->query->getFormData(),
        );

        return Inertia::render(
            'TimeEntries/Edit',
            $data
        );
    }

    /**
     * Update the specified time entry.
     *
     * Validation and authorisation are handled upstream by
     * UpdateTimeEntryRequest. The service refuses an entry whose timesheet
     * is locked.
     */
    public function update(
        UpdateTimeEntryRequest $request,
        TimeEntry $timeEntry
    ): JsonResponse|RedirectResponse {
        $timeEntry = $this->management->update(
            $request,
            $timeEntry
        );

        if ($request->wantsJson()) {
            return response()->json([
                'id' => $timeEntry->id,
            ]);
        }

        return redirect()
            ->route(
                'time-entries.show',
                $timeEntry->id
            )
            ->with(
                'success',
                'Time entry updated.'
            );
    }

    /**
     * Soft delete a time entry.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        TimeEntry $timeEntry
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $timeEntry
        );

        $this->management->destroy(
            $timeEntry,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json([
                'deleted' => true,
            ]);
        }

        return redirect()
            ->route('time-entries.index')
            ->with(
                'success',
                'Time entry deleted.'
            );
    }

    /**
     * Restore a soft-deleted time entry.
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
        $timeEntry = TimeEntry::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $timeEntry
        );

        $timeEntry = $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json([
                'id' => $timeEntry->id,
            ]);
        }

        return redirect()
            ->route(
                'time-entries.show',
                $timeEntry->id
            )
            ->with(
                'success',
                'Time entry restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted time entry.
     *
     * Only records that are already soft-deleted can be force deleted.
     *
     * Authorises via the 'forceDelete' policy before proceeding.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $timeEntry = TimeEntry::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $timeEntry
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json([
                'deleted' => true,
            ]);
        }

        return redirect()
            ->route('time-entries.index')
            ->with(
                'success',
                'Time entry permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple time entries.
     *
     * Authorises each entry individually via the 'delete' policy. Entries
     * whose timesheet does not allow deletion are skipped.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            TimeEntry::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (TimeEntry $timeEntry) => $this->authorize('delete', $timeEntry)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('time-entries.index')
            ->with(
                'success',
                count($result['deleted']).' time entries deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted time entries.
     *
     * Authorises each entry individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            TimeEntry::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (TimeEntry $timeEntry) => $this->authorize('restore', $timeEntry)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('time-entries.index')
            ->with(
                'success',
                count($result['restored']).' time entries restored.'
            );
    }

    /**
     * Search the work items the user can log time against.
     *
     * Validation and authorisation are handled upstream by
     * TimeableOptionsRequest.
     */
    public function timeableOptions(
        TimeableOptionsRequest $request,
        TimeableSearchService $search
    ): JsonResponse {
        return response()->json(
            $search->search(
                $request->validated('type'),
                $request->validated('search'),
                $request->user()
            )
        );
    }

    /**
     * Parse and validate an uploaded CSV, returning a per-row preview
     * without persisting anything.
     *
     * Authorisation is handled by ImportTimeEntryRequest::authorize().
     */
    public function importPreview(ImportTimeEntryRequest $request): JsonResponse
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
            TimeEntry::class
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

    /**
     * Export the time entries the user can see as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding. The export is
     * scoped to the authenticated user's visible entries.
     */
    public function export(Request $request): StreamedResponse
    {
        $this->authorize(
            'export',
            TimeEntry::class
        );

        return $this->management->export(
            $request->user(),
            $this->filters($request)
        );
    }

    /**
     * Read the allowed query filters, discarding anything that is not a string.
     *
     * @return array<string, string>
     */
    private function filters(Request $request): array
    {
        return array_filter(
            $request->only(self::FILTER_KEYS),
            'is_string'
        );
    }
}

