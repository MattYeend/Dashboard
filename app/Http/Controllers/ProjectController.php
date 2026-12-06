<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Projects\ImportProjectRequest;
use App\Http\Requests\Projects\StoreProjectRequest;
use App\Http\Requests\Projects\UpdateProjectRequest;
use App\Models\Project;
use App\Models\Task;
use App\Services\Projects\ManagementService;
use App\Services\Projects\ProgressService;
use App\Services\Projects\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectController extends Controller
{
    use AuthorizesRequests;

    /**
     * Inject the required services into the controller.
     */
    public function __construct(
        protected readonly ManagementService $management,
        protected readonly QueryService $query,
        protected readonly ProgressService $progress,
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
            Project::class
        );

        $data = $this->query->getPaginated(
            $request->user(),
            $request->only([
                'search',
                'status_id',
                'owner_id',
                'company_id',
                'sort_by',
                'sort_direction',
                'trashed',
                'per_page',
            ])
        );

        return Inertia::render(
            'Projects/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new project.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            Project::class
        );

        return Inertia::render(
            'Projects/Create',
            $this->query->getFormData()
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreProjectRequest.
     */
    public function store(StoreProjectRequest $request): JsonResponse|RedirectResponse
    {
        $project = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($project, 201);
        }

        return redirect()
            ->route(
                'projects.show',
                $project->id
            )
            ->with(
                'success',
                'Project created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     *
     * The task list is only included when the user may view tasks, so linking tasks to projects does not widen what a user can see.
     */
    public function show(
        Project $project,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $project
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $project
            ),
            [
                'canEdit' => $request->user()->can('update', $project),
                'progress' => $this->progress->for($project),
                'tasks' => $request->user()->can('viewAny', Task::class)
                    ? $project->tasks()
                        ->with([
                            'status:id,title,system_key',
                            'assignee:id,name',
                        ])
                        ->orderBy('due_date')
                        ->limit(100)
                        ->get([
                            'id',
                            'title',
                            'due_date',
                            'status_id',
                            'assigned_to',
                            'project_id',
                        ])
                    : [],
            ],
        );

        return Inertia::render(
            'Projects/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing project.
     *
     * Authorises via the 'update' policy before rendering.
     *
     * Projects in a status that does not allow editing are rejected by the policy.
     */
    public function edit(
        Project $project,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $project
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $project
            ),
            $this->query->getFormData(),
        );

        return Inertia::render(
            'Projects/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateProjectRequest.
     */
    public function update(
        UpdateProjectRequest $request,
        Project $project
    ): JsonResponse|RedirectResponse {
        $project = $this->management->update(
            $request,
            $project
        );

        if ($request->wantsJson()) {
            return response()->json($project);
        }

        return redirect()
            ->route(
                'projects.show',
                $project->id
            )
            ->with(
                'success',
                'Project updated.'
            );
    }

    /**
     * Soft delete a project.
     *
     * Authorises via the 'delete' policy before proceeding.
     *
     * Projects in a status that does not allow deletion are rejected by the policy.
     */
    public function destroy(
        Request $request,
        Project $project
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $project
        );

        $this->management->destroy(
            $project,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('projects.index')
            ->with(
                'success',
                'Project deleted.'
            );
    }

    /**
     * Restore a soft-deleted project.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $project = Project::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $project
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('projects.index')
            ->with(
                'success',
                'Project restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted project.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $project = Project::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $project
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('projects.index')
            ->with(
                'success',
                'Project permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple projects.
     *
     * Authorises each project individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            Project::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Project $project) => $this->authorize('delete', $project)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('projects.index')
            ->with(
                'success',
                count($result['deleted']).' projects deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted projects.
     *
     * Authorises each project individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            Project::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Project $project) => $this->authorize('restore', $project)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('projects.index')
            ->with(
                'success',
                count($result['restored']).' projects restored.'
            );
    }

    /**
     * Import projects from an uploaded CSV file.
     *
     * Authorisation is handled by ImportProjectRequest::authorize().
     */
    public function import(ImportProjectRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('projects.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export projects matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): StreamedResponse
    {
        $this->authorize(
            'export',
            Project::class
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
     * Authorisation is handled by ImportProjectRequest::authorize().
     */
    public function importPreview(ImportProjectRequest $request): JsonResponse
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
            Project::class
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
