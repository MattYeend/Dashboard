<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Milestones\CompleteMilestone;
use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Milestones\ImportMilestoneRequest;
use App\Http\Requests\Milestones\StoreMilestoneRequest;
use App\Http\Requests\Milestones\UpdateMilestoneRequest;
use App\Models\Milestone;
use App\Models\Project;
use App\Services\Milestones\ManagementService;
use App\Services\Milestones\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MilestoneController extends Controller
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
     * Display a listing of the project's milestones.
     *
     * Authorises 'view' on the project and 'viewAny' on milestones.
     */
    public function index(
        Project $project,
        Request $request
    ): Response {
        $this->authoriseProject($project);

        $this->authorize(
            'viewAny',
            Milestone::class
        );

        $data = $this->query->getPaginated(
            $request->user(),
            $project,
            $request->only([
                'search',
                'state',
                'sort_by',
                'sort_direction',
                'trashed',
                'per_page',
            ])
        );

        return Inertia::render(
            'Milestones/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new milestone.
     *
     * Authorises 'view' on the project and 'create' on milestones.
     */
    public function create(Project $project): Response
    {
        $this->authoriseProject($project);

        $this->authorize(
            'create',
            Milestone::class
        );

        return Inertia::render(
            'Milestones/Create',
            $this->query->getFormData($project)
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreMilestoneRequest.
     */
    public function store(
        StoreMilestoneRequest $request,
        Project $project
    ): JsonResponse|RedirectResponse {
        $milestone = $this->management->store(
            $project,
            $request
        );

        if ($request->wantsJson()) {
            return response()->json($milestone, 201);
        }

        return redirect()
            ->route(
                'projects.milestones.show',
                [$project, $milestone]
            )
            ->with(
                'success',
                'Milestone created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises 'view' on the project and on the milestone.
     */
    public function show(
        Project $project,
        Milestone $milestone,
        Request $request
    ): Response {
        $this->authoriseProject($project);

        $this->authorize(
            'view',
            $milestone
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $project,
                $milestone
            ),
            ['canEdit' => $request->user()->can('update', $milestone)],
        );

        return Inertia::render(
            'Milestones/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing milestone.
     *
     * Authorises 'view' on the project and 'update' on the milestone.
     */
    public function edit(
        Project $project,
        Milestone $milestone,
        Request $request
    ): Response {
        $this->authoriseProject($project);

        $this->authorize(
            'update',
            $milestone
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $project,
                $milestone
            ),
            $this->query->getFormData($project),
        );

        return Inertia::render(
            'Milestones/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateMilestoneRequest.
     */
    public function update(
        UpdateMilestoneRequest $request,
        Project $project,
        Milestone $milestone
    ): JsonResponse|RedirectResponse {
        $milestone = $this->management->update(
            $request,
            $milestone
        );

        if ($request->wantsJson()) {
            return response()->json($milestone);
        }

        return redirect()
            ->route(
                'projects.milestones.show',
                [$project, $milestone]
            )
            ->with(
                'success',
                'Milestone updated.'
            );
    }

    /**
     * Soft delete a milestone.
     *
     * Authorises 'view' on the project and 'delete' on the milestone.
     */
    public function destroy(
        Request $request,
        Project $project,
        Milestone $milestone
    ): JsonResponse|RedirectResponse {
        $this->authoriseProject($project);

        $this->authorize(
            'delete',
            $milestone
        );

        $this->management->destroy(
            $milestone,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('projects.milestones.index', $project)
            ->with(
                'success',
                'Milestone deleted.'
            );
    }

    /**
     * Restore a soft-deleted milestone.
     *
     * Resolves the trashed model inside the project manually since route
     * model binding excludes soft-deleted records by default.
     */
    public function restore(
        Project $project,
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $this->authoriseProject($project);

        $milestone = Milestone::onlyTrashed()
            ->where('project_id', $project->id)
            ->findOrFail($id);

        $this->authorize(
            'restore',
            $milestone
        );

        $this->management->restore(
            $project,
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('projects.milestones.index', $project)
            ->with(
                'success',
                'Milestone restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted milestone.
     *
     * Only records that are already soft-deleted, and that belong to the
     * project, can be force deleted.
     */
    public function forceDelete(
        Project $project,
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $this->authoriseProject($project);

        $milestone = Milestone::onlyTrashed()
            ->where('project_id', $project->id)
            ->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $milestone
        );

        $this->management->forceDelete(
            $project,
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('projects.milestones.index', $project)
            ->with(
                'success',
                'Milestone permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple milestones of the project.
     *
     * Authorises each milestone individually via the 'delete' policy.
     */
    public function bulkDelete(
        Project $project,
        BulkIdsRequest $request
    ): JsonResponse|RedirectResponse {
        $this->authoriseProject($project);

        $this->authorize(
            'bulkDelete',
            Milestone::class
        );

        $result = $this->management->bulkDelete(
            $project,
            $request->validated('ids'),
            $request->user(),
            fn (Milestone $milestone) => $this->authorize('delete', $milestone)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('projects.milestones.index', $project)
            ->with(
                'success',
                count($result['deleted']).' milestones deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted milestones of the project.
     *
     * Authorises each milestone individually via the 'restore' policy.
     */
    public function bulkRestore(
        Project $project,
        BulkIdsRequest $request
    ): JsonResponse|RedirectResponse {
        $this->authoriseProject($project);

        $this->authorize(
            'bulkRestore',
            Milestone::class
        );

        $result = $this->management->bulkRestore(
            $project,
            $request->validated('ids'),
            $request->user(),
            fn (Milestone $milestone) => $this->authorize('restore', $milestone)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('projects.milestones.index', $project)
            ->with(
                'success',
                count($result['restored']).' milestones restored.'
            );
    }

    /**
     * Import milestones into the project from an uploaded CSV file.
     *
     * Authorisation is handled by ImportMilestoneRequest::authorize().
     */
    public function import(
        Project $project,
        ImportMilestoneRequest $request
    ): JsonResponse|RedirectResponse {
        $result = $this->management->import(
            $project,
            $request
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('projects.milestones.index', $project)
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export the project's milestones matching the current filters as a
     * CSV download.
     *
     * Authorises 'view' on the project and 'export' on milestones.
     */
    public function export(
        Project $project,
        Request $request
    ): StreamedResponse {
        $this->authoriseProject($project);

        $this->authorize(
            'export',
            Milestone::class
        );

        return $this->management->export(
            $project,
            $request->only([
                'search',
                'state',
                'trashed',
            ])
        );
    }

    /**
     * Parse and validate an uploaded CSV, returning a per-row preview
     * without persisting anything.
     *
     * Authorisation is handled by ImportMilestoneRequest::authorize().
     */
    public function importPreview(
        Project $project,
        ImportMilestoneRequest $request
    ): JsonResponse {
        $importer = $this->management->importer($project);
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
     * Authorises 'view' on the project and 'import' on milestones.
     */
    public function importCommit(
        Project $project,
        Request $request
    ): JsonResponse {
        $this->authoriseProject($project);

        $this->authorize(
            'import',
            Milestone::class
        );

        $request->validate([
            'token' => [
                'required',
                'uuid',
            ],
        ]);

        try {
            $result = $this->management->importer($project)->commit(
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
     * Mark a milestone as completed.
     *
     * Authorises via the 'update' policy before proceeding. Scoped route
     * binding guarantees the milestone belongs to the given project.
     */
    public function complete(
        Project $project,
        Milestone $milestone,
        Request $request,
        CompleteMilestone $action
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'update',
            $milestone
        );

        $milestone = $action(
            $milestone,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json($milestone);
        }

        return redirect()
            ->route('projects.show', $project)
            ->with(
                'success',
                'Milestone completed.'
            );
    }

    /**
     * Milestones can only be reached through a project the user can view.
     */
    private function authoriseProject(Project $project): void
    {
        $this->authorize(
            'view',
            $project
        );
    }
}
