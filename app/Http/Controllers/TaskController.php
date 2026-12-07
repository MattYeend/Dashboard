<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Tasks\ImportTaskRequest;
use App\Http\Requests\Tasks\StoreTaskRequest;
use App\Http\Requests\Tasks\UpdateTaskRequest;
use App\Models\Task;
use App\Services\Tasks\ManagementService;
use App\Services\Tasks\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaskController extends Controller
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
            Task::class
        );

        $data = $this->query->getPaginated(
            $request->user(),
            $request->only([
                'search',
                'sort_by',
                'sort_direction',
                'trashed',
                'per_page',
                'status_id',
                'assigned_to',
                'project_id',
            ])
        );

        return Inertia::render(
            'Tasks/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new task.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            Task::class
        );

        return Inertia::render(
            'Tasks/Create',
            $this->query->getFormData()
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreTaskRequest.
     */
    public function store(StoreTaskRequest $request): JsonResponse|RedirectResponse
    {
        $task = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($task, 201);
        }

        return redirect()
            ->route(
                'tasks.show',
                $task->id
            )
            ->with(
                'success',
                'Task created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        Task $task,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $task
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $task
            ),
            ['canEdit' => $request->user()->can('update', $task)],
        );

        return Inertia::render(
            'Tasks/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing task.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        Task $task,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $task
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $task
            ),
            $this->query->getFormData(),
        );

        return Inertia::render(
            'Tasks/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateTaskRequest.
     */
    public function update(
        UpdateTaskRequest $request,
        Task $task
    ): JsonResponse|RedirectResponse {
        $task = $this->management->update(
            $request,
            $task
        );

        if ($request->wantsJson()) {
            return response()->json($task);
        }

        return redirect()
            ->route(
                'tasks.show',
                $task->id
            )
            ->with(
                'success',
                'Task updated.'
            );
    }

    /**
     * Soft delete a task.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        Task $task
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $task
        );

        $this->management->destroy(
            $task,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('tasks.index')
            ->with(
                'success',
                'Task deleted.'
            );
    }

    /**
     * Restore a soft-deleted task.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $task = Task::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $task
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('tasks.index')
            ->with(
                'success',
                'Task restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted task.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $task = Task::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $task
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('tasks.index')
            ->with(
                'success',
                'Task permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple tasks.
     *
     * Authorises each task individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            Task::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Task $task) => $this->authorize('delete', $task)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('tasks.index')
            ->with(
                'success',
                count($result['deleted']).' tasks deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted tasks.
     *
     * Authorises each task individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            Task::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Task $task) => $this->authorize('restore', $task)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('tasks.index')
            ->with(
                'success',
                count($result['restored']).' tasks restored.'
            );
    }

    /**
     * Import tasks from an uploaded CSV file.
     *
     * Authorisation is handled by ImportTaskRequest::authorize().
     */
    public function import(ImportTaskRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('tasks.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export tasks matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            Task::class
        );

        return $this->management->export(
            $request->only([
                'search',
                'trashed',
                'status_id',
                'assigned_to',
                'project_id',
            ])
        );
    }

    /**
     * Parse and validate an uploaded CSV, returning a per-row preview
     * without persisting anything.
     *
     * Authorisation is handled by ImportTaskRequest::authorize().
     */
    public function importPreview(ImportTaskRequest $request): JsonResponse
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
            Task::class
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
