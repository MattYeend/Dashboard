<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\ProjectStatuses\ImportProjectStatusRequest;
use App\Http\Requests\ProjectStatuses\StoreProjectStatusRequest;
use App\Http\Requests\ProjectStatuses\UpdateProjectStatusRequest;
use App\Models\ProjectStatus;
use App\Services\ProjectStatuses\ManagementService;
use App\Services\ProjectStatuses\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectStatusController extends Controller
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
     * Passes paginated project statuses to the ProjectStatuses/Index Inertia page.
     *
     * Authorises via the 'viewAny' policy before returning data.
     */
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('viewAny', ProjectStatus::class);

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

        return Inertia::render('ProjectStatuses/Index', $data);
    }

    /**
     * Show the form for creating a new resource.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): InertiaResponse
    {
        $this->authorize('create', ProjectStatus::class);

        $data = $this->query->getFormData();

        return Inertia::render('ProjectStatuses/Create', $data);
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation is handled upstream by StoreProjectStatusRequest, which also
     * implicitly authorises the operation via its authorize() method.
     */
    public function store(
        StoreProjectStatusRequest $request
    ): JsonResponse|RedirectResponse {
        $projectStatus = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($projectStatus, 201);
        }

        return redirect()->route('project-statuses.show', $projectStatus->id);
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        ProjectStatus $projectStatus,
        Request $request
    ): InertiaResponse {
        $this->authorize('view', $projectStatus);

        $data = $this->query->getById(
            $request->user(),
            $projectStatus
        );

        return Inertia::render('ProjectStatuses/Show', $data);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        ProjectStatus $projectStatus,
        Request $request
    ): InertiaResponse {
        $this->authorize('update', $projectStatus);

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $projectStatus
            ),
            $this->query->getFormData()
        );

        return Inertia::render('ProjectStatuses/Edit', $data);
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation is handled upstream by UpdateProjectStatusRequest, which also
     * implicitly authorises the operation via its authorize() method.
     */
    public function update(
        UpdateProjectStatusRequest $request,
        ProjectStatus $projectStatus
    ): JsonResponse|RedirectResponse {
        $projectStatus = $this->management->update(
            $request,
            $projectStatus
        );

        if ($request->wantsJson()) {
            return response()->json($projectStatus);
        }

        return redirect()->route('project-statuses.show', $projectStatus->id);
    }

    /**
     * Remove the specified resource from storage.
     *
     * Authorises via the 'delete' policy before proceeding. System statuses
     * are rejected by the policy.
     */
    public function destroy(
        Request $request,
        ProjectStatus $projectStatus
    ): JsonResponse|RedirectResponse {
        $this->authorize('delete', $projectStatus);

        $this->management->destroy(
            $projectStatus,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()->route('project-statuses.index');
    }

    /**
     * Restore a soft-deleted project status.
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
        $projectStatus = ProjectStatus::onlyTrashed()->findOrFail($id);

        $this->authorize('restore', $projectStatus);

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()->route('project-statuses.index');
    }

    /**
     * Permanently delete a soft-deleted project status.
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
        $projectStatus = ProjectStatus::onlyTrashed()->findOrFail($id);

        $this->authorize('forceDelete', $projectStatus);

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()->route('project-statuses.index');
    }

    /**
     * Bulk soft-delete multiple project statuses.
     *
     * Authorises each project status individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize('bulkDelete', ProjectStatus::class);

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (ProjectStatus $projectStatus) => $this->authorize('delete', $projectStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()->route('project-statuses.index');
    }

    /**
     * Bulk restore multiple soft-deleted project statuses.
     *
     * Authorises each project status individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize('bulkRestore', ProjectStatus::class);

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (ProjectStatus $projectStatus) => $this->authorize('restore', $projectStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()->route('project-statuses.index');
    }

    /**
     * Import project statuses from an uploaded CSV file.
     *
     * Authorisation is handled by ImportProjectStatusRequest::authorize().
     */
    public function import(ImportProjectStatusRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('project-statuses.index')
            ->with('import_result', $result);
    }

    /**
     * Export project statuses matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): StreamedResponse
    {
        $this->authorize('export', ProjectStatus::class);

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
     * Authorisation is handled by ImportProjectStatusRequest::authorize().
     */
    public function importPreview(ImportProjectStatusRequest $request): JsonResponse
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
        $this->authorize('import', ProjectStatus::class);

        $request->validate(['token' => ['required', 'uuid']]);

        return response()->json($this->management->importer()->commit($request->input('token'), $request->user()->id));
    }
}
