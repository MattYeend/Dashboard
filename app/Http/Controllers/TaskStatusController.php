<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\TaskStatuses\ImportTaskStatusRequest;
use App\Http\Requests\TaskStatuses\StoreTaskStatusRequest;
use App\Http\Requests\TaskStatuses\UpdateTaskStatusRequest;
use App\Models\TaskStatus;
use App\Services\TaskStatuses\ManagementService;
use App\Services\TaskStatuses\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaskStatusController extends Controller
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
            TaskStatus::class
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
            'TaskStatuses/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new task status.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            TaskStatus::class
        );

        return Inertia::render('TaskStatuses/Create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreTaskStatusRequest.
     */
    public function store(StoreTaskStatusRequest $request): JsonResponse|RedirectResponse
    {
        $taskStatus = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($taskStatus, 201);
        }

        return redirect()
            ->route(
                'task-statuses.show',
                $taskStatus->id
            )
            ->with(
                'success',
                'Task status created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        TaskStatus $taskStatus,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $taskStatus
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $taskStatus
            ),
            ['canEdit' => $request->user()->can('update', $taskStatus)],
        );

        return Inertia::render(
            'TaskStatuses/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing task status.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        TaskStatus $taskStatus,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $taskStatus
        );

        $data = $this->query->getById(
            $request->user(),
            $taskStatus
        );

        return Inertia::render(
            'TaskStatuses/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateTaskStatusRequest.
     */
    public function update(
        UpdateTaskStatusRequest $request,
        TaskStatus $taskStatus
    ): JsonResponse|RedirectResponse {
        $taskStatus = $this->management->update(
            $request,
            $taskStatus
        );

        if ($request->wantsJson()) {
            return response()->json($taskStatus);
        }

        return redirect()
            ->route(
                'task-statuses.show',
                $taskStatus->id
            )
            ->with(
                'success',
                'Task status updated.'
            );
    }

    /**
     * Soft delete a task status.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        TaskStatus $taskStatus
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $taskStatus
        );

        $this->management->destroy(
            $taskStatus,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('task-statuses.index')
            ->with(
                'success',
                'Task status deleted.'
            );
    }

    /**
     * Restore a soft-deleted task status.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $taskStatus = TaskStatus::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $taskStatus
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('task-statuses.index')
            ->with(
                'success',
                'Task status restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted task status.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $taskStatus = TaskStatus::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $taskStatus
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('task-statuses.index')
            ->with(
                'success',
                'Task status permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple task statuses.
     *
     * Authorises each task status individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            TaskStatus::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (TaskStatus $taskStatus) => $this->authorize('delete', $taskStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('task-statuses.index')
            ->with(
                'success',
                count($result['deleted']).' task statuses deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted task statuses.
     *
     * Authorises each task status individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            TaskStatus::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (TaskStatus $taskStatus) => $this->authorize('restore', $taskStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('task-statuses.index')
            ->with(
                'success',
                count($result['restored']).' task statuses restored.'
            );
    }

    /**
     * Import task statuses from an uploaded CSV file.
     *
     * Authorisation is handled by ImportTaskStatusRequest::authorize().
     */
    public function import(ImportTaskStatusRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('task-statuses.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export task statuses matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            TaskStatus::class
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
     * Authorisation is handled by ImportTaskStatusRequest::authorize().
     */
    public function importPreview(ImportTaskStatusRequest $request): JsonResponse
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
            TaskStatus::class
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
