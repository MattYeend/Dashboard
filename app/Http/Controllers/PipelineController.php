<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Pipelines\ImportPipelineRequest;
use App\Http\Requests\Pipelines\StorePipelineRequest;
use App\Http\Requests\Pipelines\UpdatePipelineRequest;
use App\Models\Pipeline;
use App\Services\Pipelines\ManagementService;
use App\Services\Pipelines\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PipelineController extends Controller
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
            Pipeline::class
        );

        $data = $this->query->getPaginated(
            $request->user(),
            $request->only([
                'search',
                'sort_by',
                'sort_direction',
                'trashed',
                'per_page',
                'assigned_to',
            ])
        );

        return Inertia::render(
            'Pipelines/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new pipeline.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(Request $request): Response
    {
        $this->authorize(
            'create',
            Pipeline::class
        );

        return Inertia::render(
            'Pipelines/Create',
            $this->query->getCreateData($request->user())
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StorePipelineRequest.
     */
    public function store(StorePipelineRequest $request): JsonResponse|RedirectResponse
    {
        $pipeline = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($pipeline, 201);
        }

        return redirect()
            ->route(
                'pipelines.show',
                $pipeline->id
            )
            ->with(
                'success',
                'Pipeline created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        Pipeline $pipeline,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $pipeline
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $pipeline
            ),
            ['canEdit' => $request->user()->can('update', $pipeline)],
        );

        return Inertia::render(
            'Pipelines/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing pipeline.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        Pipeline $pipeline,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $pipeline
        );

        $data = $this->query->getById(
            $request->user(),
            $pipeline
        );

        return Inertia::render(
            'Pipelines/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdatePipelineRequest.
     */
    public function update(
        UpdatePipelineRequest $request,
        Pipeline $pipeline
    ): JsonResponse|RedirectResponse {
        $pipeline = $this->management->update(
            $request,
            $pipeline
        );

        if ($request->wantsJson()) {
            return response()->json($pipeline);
        }

        return redirect()
            ->route(
                'pipelines.show',
                $pipeline->id
            )
            ->with(
                'success',
                'Pipeline updated.'
            );
    }

    /**
     * Soft delete a pipeline.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        Pipeline $pipeline
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $pipeline
        );

        $this->management->destroy(
            $pipeline,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('pipelines.index')
            ->with(
                'success',
                'Pipeline deleted.'
            );
    }

    /**
     * Restore a soft-deleted pipeline.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $pipeline = Pipeline::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $pipeline
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('pipelines.index')
            ->with(
                'success',
                'Pipeline restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted pipeline.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $pipeline = Pipeline::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $pipeline
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('pipelines.index')
            ->with(
                'success',
                'Pipeline permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple pipelines.
     *
     * Authorises each pipeline individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            Pipeline::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Pipeline $pipeline) => $this->authorize('delete', $pipeline)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('pipelines.index')
            ->with(
                'success',
                count($result['deleted']).' pipelines deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted pipelines.
     *
     * Authorises each pipeline individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            Pipeline::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Pipeline $pipeline) => $this->authorize('restore', $pipeline)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('pipelines.index')
            ->with(
                'success',
                count($result['restored']).' pipelines restored.'
            );
    }

    /**
     * Import pipelines from an uploaded CSV file.
     *
     * Authorisation is handled by ImportPipelineRequest::authorize().
     */
    public function import(ImportPipelineRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('pipelines.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export pipelines matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            Pipeline::class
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
     * Authorisation is handled by ImportPipelineRequest::authorize().
     */
    public function importPreview(ImportPipelineRequest $request): JsonResponse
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
            Pipeline::class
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
