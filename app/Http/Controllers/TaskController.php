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
        private readonly QueryService $query,
        private readonly ManagementService $management,
    ) {}

    /**
     * Display a listing of the resource.
     *
     * Passes paginated tasks to the Tasks/Index Inertia page.
     *
     * Authorises via the 'viewAny' policy before returning data.
     */
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Task::class);

        $data = $this->query->getPaginated(
            $request->user(),
            request()->only([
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

        return Inertia::render('Tasks/Index', $data);
    }

    /**
     * Show the form for creating a new resource.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize('create', Task::class);

        $data = $this->query->getFormData();

        return Inertia::render('Tasks/Create', $data);
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation is handled upstream by StoreTaskRequest.
     *
     * After storing, an audit log entry is written against the
     * authenticated user.
     */
    public function store(
        StoreTaskRequest $request
    ): JsonResponse|RedirectResponse {
        $task = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($task, 201);
        }

        return redirect()->route('tasks.show', $task->id);
    }

    /**
     * Display the specified resource.
     *
     * Passes a single task to the Tasks/Show Inertia page.
     *
     * Authorises via the 'view' and 'access' policies before rendering.
     */
    public function show(
        Task $task,
        Request $request
    ): Response {
        $this->authorize('view', $task);

        $data = $this->query->getById(
            $request->user(),
            $task
        );

        return Inertia::render('Tasks/Show', $data);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        Task $task,
        Request $request
    ): Response {
        $this->authorize('update', $task);

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $task
            ),
            $this->query->getFormData()
        );

        return Inertia::render('Tasks/Edit', $data);
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation is handled upstream by UpdateTaskRequest, which also
     * implicitly authorises the operation via its authorize() method.
     *
     * After updating, an audit log entry is written against the authenticated
     * user.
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

        return redirect()->route('tasks.show', $task->id);
    }

    /**
     * Remove the specified resource from storage.
     *
     * Authorises via the 'delete' policy before proceeding.
     *
     * The audit log entry is written before the deletion so that the
     * task instance is still fully accessible during logging.
     */
    public function destroy(
        Request $request,
        Task $task
    ): JsonResponse|RedirectResponse {
        $this->authorize('delete', $task);

        $this->management->destroy(
            $task,
            $request->user()
        );

        if (request()->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()->route('tasks.index');
    }

    /**
     * Restore a soft-deleted task.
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
        $task = Task::onlyTrashed()->findOrFail($id);

        $this->authorize('restore', $task);

        $this->management->restore(
            $id,
            $request->user()
        );

        if (request()->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()->route('tasks.index');
    }

    /**
     * Permanently delete a soft-deleted task.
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
        $task = Task::onlyTrashed()->findOrFail($id);

        $this->authorize('forceDelete', $task);

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if (request()->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()->route('tasks.index');
    }

    /**
     * Bulk soft-delete multiple tasks.
     *
     * Authorises each task individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize('bulkDelete', Task::class);

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Task $task) => $this->authorize('delete', $task)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()->route('tasks.index');
    }

    /**
     * Bulk restore multiple soft-deleted tasks.
     *
     * Authorises each task individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize('bulkRestore', Task::class);

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Task $task) => $this->authorize('restore', $task)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()->route('tasks.index');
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
            ->with('import_result', $result);
    }

    /**
     * Export tasks matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize('export', Task::class);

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
        $this->authorize('import', Task::class);

        $request->validate(['token' => ['required', 'uuid']]);

        return response()->json($this->management->importer()->commit($request->input('token'), $request->user()->id));
    }
}
