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
use Inertia\Response as InertiaResponse;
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
        private readonly QueryService $query,
        private readonly ManagementService $management,
    ) {}

    /**
     * Display a listing of the resource.
     *
     * Passes paginated time entries to the TimeEntries/Index Inertia page. A
     * user without 'view any time entry' only receives their own entries.
     *
     * Authorises via the 'viewAny' policy before returning data.
     */
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('viewAny', TimeEntry::class);

        $data = $this->query->getPaginated(
            $request->user(),
            $request->only(self::FILTER_KEYS)
        );

        return Inertia::render('TimeEntries/Index', $data);
    }

    /**
     * Show the form for creating a new resource.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): InertiaResponse
    {
        $this->authorize('create', TimeEntry::class);

        $data = $this->query->getFormData();

        return Inertia::render('TimeEntries/Create', $data);
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation is handled upstream by StoreTimeEntryRequest, which also
     * implicitly authorises the operation via its authorize() method. The
     * time entry always belongs to the authenticated user.
     */
    public function store(
        StoreTimeEntryRequest $request
    ): JsonResponse|RedirectResponse {
        $timeEntry = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json(['id' => $timeEntry->id], 201);
        }

        return redirect()->route('time-entries.show', $timeEntry->id);
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before returning data.
     */
    public function show(Request $request, TimeEntry $timeEntry): InertiaResponse
    {
        $this->authorize('view', $timeEntry);

        $data = $this->query->getById($request->user(), $timeEntry);

        return Inertia::render('TimeEntries/Show', $data);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * Authorises via the 'update' policy, so the form is not offered for an
     * entry whose timesheet is submitted or approved.
     */
    public function edit(Request $request, TimeEntry $timeEntry): InertiaResponse
    {
        $this->authorize('update', $timeEntry);

        $data = array_merge(
            $this->query->getById($request->user(), $timeEntry),
            $this->query->getFormData(),
        );

        return Inertia::render('TimeEntries/Edit', $data);
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled by UpdateTimeEntryRequest. The
     * service refuses an entry whose timesheet is locked.
     */
    public function update(
        UpdateTimeEntryRequest $request,
        TimeEntry $timeEntry
    ): JsonResponse|RedirectResponse {
        $timeEntry = $this->management->update($request, $timeEntry);

        if ($request->wantsJson()) {
            return response()->json(['id' => $timeEntry->id]);
        }

        return redirect()->route('time-entries.show', $timeEntry->id);
    }

    /**
     * Remove the specified resource from storage (soft delete).
     *
     * Authorises via the 'delete' policy before deleting.
     */
    public function destroy(Request $request, TimeEntry $timeEntry): JsonResponse|RedirectResponse
    {
        $this->authorize('delete', $timeEntry);

        $this->management->destroy($timeEntry, $request->user());

        if ($request->wantsJson()) {
            return response()->json(['deleted' => true]);
        }

        return redirect()->route('time-entries.index');
    }

    /**
     * Restore a soft-deleted resource.
     *
     * Authorises via the 'restore' policy before restoring.
     */
    public function restore(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $this->authorize('restore', TimeEntry::withTrashed()->findOrFail($id));

        $timeEntry = $this->management->restore($id, $request->user());

        if ($request->wantsJson()) {
            return response()->json(['id' => $timeEntry->id]);
        }

        return redirect()->route('time-entries.show', $timeEntry->id);
    }

    /**
     * Permanently delete a soft-deleted resource.
     *
     * Authorises via the 'forceDelete' policy before deleting.
     */
    public function forceDelete(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $this->authorize('forceDelete', TimeEntry::withTrashed()->findOrFail($id));

        $this->management->forceDelete($id, $request->user());

        if ($request->wantsJson()) {
            return response()->json(['deleted' => true]);
        }

        return redirect()->route('time-entries.index');
    }

    /**
     * Soft delete several resources at once.
     *
     * Each row is authorised individually. Entries whose timesheet does not
     * allow deletion are skipped.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize('bulkDelete', TimeEntry::class);

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (TimeEntry $timeEntry) => $this->authorize('delete', $timeEntry),
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()->route('time-entries.index');
    }

    /**
     * Restore several soft-deleted resources at once.
     *
     * Each row is authorised individually.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize('bulkRestore', TimeEntry::class);

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (TimeEntry $timeEntry) => $this->authorize('restore', $timeEntry),
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()->route('time-entries.index');
    }

    /**
     * Search the work items the user can log time against.
     *
     * Authorisation and validation are handled by TimeableOptionsRequest.
     */
    public function timeableOptions(
        TimeableOptionsRequest $request,
        TimeableSearchService $search
    ): JsonResponse {
        return response()->json($search->search(
            $request->validated('type'),
            $request->validated('search'),
            $request->user(),
        ));
    }

    /**
     * Upload a CSV and return a preview of what the import would do.
     *
     * Authorisation and file validation are handled by ImportTimeEntryRequest.
     */
    public function importPreview(ImportTimeEntryRequest $request): JsonResponse
    {
        $importer = $this->management->importer();

        $token = $importer->storeUpload($request->file('file'), $request->user()->id);

        return response()->json([
            'token' => $token,
            ...$importer->preview($token, $request->user()->id),
        ]);
    }

    /**
     * Commit a previously previewed import.
     */
    public function importCommit(Request $request): JsonResponse
    {
        $this->authorize('import', TimeEntry::class);

        $validated = $request->validate([
            'token' => ['required', 'string', 'max:100'],
        ]);

        return response()->json(
            $this->management->importer()->commit($validated['token'], $request->user()->id)
        );
    }

    /**
     * Export the time entries the user can see as a CSV download.
     *
     * Authorises via the 'export' policy. The export is scoped to the
     * authenticated user's visible entries.
     */
    public function export(Request $request): StreamedResponse
    {
        $this->authorize('export', TimeEntry::class);

        return $this->management->export(
            $request->user(),
            $request->only(self::FILTER_KEYS)
        );
    }
}
