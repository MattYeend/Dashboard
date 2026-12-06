<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\PipelineStatuses\ImportPipelineStatusRequest;
use App\Http\Requests\PipelineStatuses\StorePipelineStatusRequest;
use App\Http\Requests\PipelineStatuses\UpdatePipelineStatusRequest;
use App\Models\PipelineStatus;
use App\Services\PipelineStatuses\ManagementService;
use App\Services\PipelineStatuses\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PipelineStatusController extends Controller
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
            PipelineStatus::class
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
            'PipelineStatuses/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new pipeline status.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            PipelineStatus::class
        );

        return Inertia::render('PipelineStatuses/Create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StorePipelineStatusRequest.
     */
    public function store(StorePipelineStatusRequest $request): JsonResponse|RedirectResponse
    {
        $pipelineStatus = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($pipelineStatus, 201);
        }

        return redirect()
            ->route(
                'pipeline-statuses.show',
                $pipelineStatus->id
            )
            ->with(
                'success',
                'Pipeline status created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        PipelineStatus $pipelineStatus,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $pipelineStatus
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $pipelineStatus
            ),
            ['canEdit' => $request->user()->can('update', $pipelineStatus)],
        );

        return Inertia::render(
            'PipelineStatuses/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing pipeline status.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        PipelineStatus $pipelineStatus,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $pipelineStatus
        );

        $data = $this->query->getById(
            $request->user(),
            $pipelineStatus
        );

        return Inertia::render(
            'PipelineStatuses/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdatePipelineStatusRequest.
     */
    public function update(
        UpdatePipelineStatusRequest $request,
        PipelineStatus $pipelineStatus
    ): JsonResponse|RedirectResponse {
        $pipelineStatus = $this->management->update(
            $request,
            $pipelineStatus
        );

        if ($request->wantsJson()) {
            return response()->json($pipelineStatus);
        }

        return redirect()
            ->route(
                'pipeline-statuses.show',
                $pipelineStatus->id
            )
            ->with(
                'success',
                'Pipeline status updated.'
            );
    }

    /**
     * Soft delete a pipeline status.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        PipelineStatus $pipelineStatus
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $pipelineStatus
        );

        $this->management->destroy(
            $pipelineStatus,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('pipeline-statuses.index')
            ->with(
                'success',
                'Pipeline status deleted.'
            );
    }

    /**
     * Restore a soft-deleted pipeline status.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $pipelineStatus = PipelineStatus::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $pipelineStatus
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('pipeline-statuses.index')
            ->with(
                'success',
                'Pipeline status restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted pipeline status.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $pipelineStatus = PipelineStatus::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $pipelineStatus
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('pipeline-statuses.index')
            ->with(
                'success',
                'Pipeline status permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple pipeline statuses.
     *
     * Authorises each pipeline status individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            PipelineStatus::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (PipelineStatus $pipelineStatus) => $this->authorize('delete', $pipelineStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('pipeline-statuses.index')
            ->with(
                'success',
                count($result['deleted']).' pipeline statuses deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted pipeline statuses.
     *
     * Authorises each pipeline status individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            PipelineStatus::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (PipelineStatus $pipelineStatus) => $this->authorize('restore', $pipelineStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('pipeline-statuses.index')
            ->with(
                'success',
                count($result['restored']).' pipeline statuses restored.'
            );
    }

    /**
     * Import pipeline statuses from an uploaded CSV file.
     *
     * Authorisation is handled by ImportPipelineStatusRequest::authorize().
     */
    public function import(ImportPipelineStatusRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('pipeline-statuses.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export pipeline statuses matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            PipelineStatus::class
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
     * Authorisation is handled by ImportPipelineStatusRequest::authorize().
     */
    public function importPreview(ImportPipelineStatusRequest $request): JsonResponse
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
            PipelineStatus::class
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
