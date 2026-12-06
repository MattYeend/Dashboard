<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\PipelineStages\BulkPipelineStageIdsRequest;
use App\Http\Requests\PipelineStages\ImportPipelineStageRequest;
use App\Http\Requests\PipelineStages\StorePipelineStageRequest;
use App\Http\Requests\PipelineStages\UpdatePipelineStageRequest;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Services\PipelineStages\ManagementService;
use App\Services\PipelineStages\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PipelineStageController extends Controller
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
     * Display a listing of the pipeline's stages.
     *
     * Authorises via the 'viewAny' policy before returning data.
     */
    public function index(
        Request $request,
        Pipeline $pipeline
    ): Response {
        $this->authorize(
            'viewAny',
            PipelineStage::class
        );

        $data = $this->query->getPaginated(
            $request->user(),
            $pipeline,
            $request->only([
                'search',
                'sort_by',
                'sort_direction',
                'trashed',
                'per_page',
            ])
        );

        return Inertia::render(
            'PipelineStages/Index',
            [
                ...$data,
                'pipeline' => [
                    'id' => $pipeline->id,
                    'title' => $pipeline->title,
                ],
            ]
        );
    }

    /**
     * Show the form for creating a new pipeline stage.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(Pipeline $pipeline): Response
    {
        $this->authorize(
            'create',
            PipelineStage::class
        );

        return Inertia::render(
            'PipelineStages/Create',
            [
                'pipeline' => [
                    'id' => $pipeline->id,
                    'title' => $pipeline->title,
                ],
            ]
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StorePipelineStageRequest.
     */
    public function store(
        StorePipelineStageRequest $request,
        Pipeline $pipeline
    ): JsonResponse|RedirectResponse {
        $pipelineStage = $this->management->store(
            $request,
            $pipeline
        );

        if ($request->wantsJson()) {
            return response()->json($pipelineStage, 201);
        }

        return redirect()
            ->route(
                'pipelines.stages.show',
                [$pipeline, $pipelineStage]
            )
            ->with(
                'success',
                'Pipeline stage created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        Request $request,
        Pipeline $pipeline,
        PipelineStage $stage
    ): Response {
        $this->authorize(
            'view',
            $stage
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $pipeline,
                $stage
            ),
            ['canEdit' => $request->user()->can('update', $stage)],
        );

        return Inertia::render(
            'PipelineStages/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing pipeline stage.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        Request $request,
        Pipeline $pipeline,
        PipelineStage $stage
    ): Response {
        $this->authorize(
            'update',
            $stage
        );

        $data = $this->query->getById(
            $request->user(),
            $pipeline,
            $stage
        );

        return Inertia::render(
            'PipelineStages/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdatePipelineStageRequest.
     */
    public function update(
        UpdatePipelineStageRequest $request,
        Pipeline $pipeline,
        PipelineStage $stage
    ): JsonResponse|RedirectResponse {
        $pipelineStage = $this->management->update(
            $request,
            $stage
        );

        if ($request->wantsJson()) {
            return response()->json($pipelineStage);
        }

        return redirect()
            ->route(
                'pipelines.stages.show',
                [$pipeline, $pipelineStage]
            )
            ->with(
                'success',
                'Pipeline stage updated.'
            );
    }

    /**
     * Soft delete a pipeline stage.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        Pipeline $pipeline,
        PipelineStage $stage
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $stage
        );

        $this->management->destroy(
            $stage,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('pipelines.stages.index', $pipeline)
            ->with(
                'success',
                'Pipeline stage deleted.'
            );
    }

    /**
     * Restore a soft-deleted pipeline stage.
     *
     * Resolves the trashed model manually, scoped to the given pipeline,
     * since route model binding excludes soft-deleted records by default.
     */
    public function restore(
        Request $request,
        Pipeline $pipeline,
        int $id
    ): JsonResponse|RedirectResponse {
        $stage = PipelineStage::onlyTrashed()
            ->where('pipeline_id', $pipeline->id)
            ->findOrFail($id);

        $this->authorize(
            'restore',
            $stage
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('pipelines.stages.index', $pipeline)
            ->with(
                'success',
                'Pipeline stage restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted pipeline stage.
     *
     * Resolves the trashed model manually, scoped to the given pipeline,
     * since route model binding excludes soft-deleted records by default.
     */
    public function forceDelete(
        Request $request,
        Pipeline $pipeline,
        int $id
    ): JsonResponse|RedirectResponse {
        $stage = PipelineStage::onlyTrashed()
            ->where('pipeline_id', $pipeline->id)
            ->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $stage
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('pipelines.stages.index', $pipeline)
            ->with(
                'success',
                'Pipeline stage permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple pipeline stages within a pipeline.
     *
     * Authorises the bulk action itself, then each pipeline stage
     * individually via the 'delete' policy.
     */
    public function bulkDelete(
        BulkPipelineStageIdsRequest $request,
        Pipeline $pipeline
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'bulkDelete',
            PipelineStage::class
        );

        $result = $this->management->bulkDelete(
            $pipeline,
            $request->validated('ids'),
            $request->user(),
            fn (PipelineStage $stage) => $this->authorize('delete', $stage)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('pipelines.stages.index', $pipeline)
            ->with(
                'success',
                count($result['deleted']).' pipeline stages deleted.'
            );
    }

    /**
     * Bulk restore soft-deleted multiple pipeline stages within a pipeline.
     *
     * Authorises the bulk action itself, then each pipeline stage
     * individually via the 'restore' policy.
     */
    public function bulkRestore(
        BulkPipelineStageIdsRequest $request,
        Pipeline $pipeline
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'bulkRestore',
            PipelineStage::class
        );

        $result = $this->management->bulkRestore(
            $pipeline,
            $request->validated('ids'),
            $request->user(),
            fn (PipelineStage $stage) => $this->authorize('restore', $stage)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('pipelines.stages.index', $pipeline)
            ->with(
                'success',
                count($result['restored']).' pipeline stages restored.'
            );
    }

    /**
     * Import pipeline stages from an uploaded CSV file, scoped to one
     * pipeline.
     *
     * Authorisation is handled by ImportPipelineStageRequest::authorize().
     */
    public function import(
        ImportPipelineStageRequest $request,
        Pipeline $pipeline
    ): JsonResponse|RedirectResponse {
        $result = $this->management->import(
            $request,
            $pipeline
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('pipelines.stages.index', $pipeline->id)
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export a pipeline's stages matching the current filters as a CSV
     * download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(
        Pipeline $pipeline,
        Request $request
    ): JsonResponse|RedirectResponse|StreamedResponse {
        $this->authorize(
            'export',
            PipelineStage::class
        );

        return $this->management->export(
            $pipeline,
            $request->only([
                'search',
                'trashed',
            ])
        );
    }

    /**
     * Parse and validate an uploaded CSV, returning a per-row preview
     * without persisting anything, scoped to one pipeline.
     *
     * Authorisation is handled by ImportPipelineStageRequest::authorize().
     */
    public function importPreview(
        ImportPipelineStageRequest $request,
        Pipeline $pipeline
    ): JsonResponse {
        $importer = $this->management->importer();
        $token = $importer->storeUpload(
            $request->file('file'),
            $request->user()->id,
            ['pipeline' => $pipeline]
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
    public function importCommit(
        Request $request,
        Pipeline $pipeline
    ): JsonResponse {
        $this->authorize(
            'import',
            PipelineStage::class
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
