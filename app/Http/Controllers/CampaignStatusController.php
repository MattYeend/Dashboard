<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\CampaignStatuses\ImportCampaignStatusRequest;
use App\Http\Requests\CampaignStatuses\StoreCampaignStatusRequest;
use App\Http\Requests\CampaignStatuses\UpdateCampaignStatusRequest;
use App\Models\CampaignStatus;
use App\Services\CampaignStatuses\ManagementService;
use App\Services\CampaignStatuses\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CampaignStatusController extends Controller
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
            CampaignStatus::class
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
            'CampaignStatuses/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new campaign status.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            CampaignStatus::class
        );

        return Inertia::render('CampaignStatuses/Create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreCampaignStatusRequest.
     */
    public function store(StoreCampaignStatusRequest $request): JsonResponse|RedirectResponse
    {
        $campaignStatus = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($campaignStatus, 201);
        }

        return redirect()
            ->route(
                'campaign-statuses.show',
                $campaignStatus->id
            )
            ->with(
                'success',
                'Campaign status created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        CampaignStatus $campaignStatus,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $campaignStatus
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $campaignStatus
            ),
            ['canEdit' => $request->user()->can('update', $campaignStatus)],
        );

        return Inertia::render(
            'CampaignStatuses/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing campaign status.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        CampaignStatus $campaignStatus,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $campaignStatus
        );

        $data = $this->query->getById(
            $request->user(),
            $campaignStatus
        );

        return Inertia::render(
            'CampaignStatuses/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateCampaignStatusRequest.
     */
    public function update(
        UpdateCampaignStatusRequest $request,
        CampaignStatus $campaignStatus
    ): JsonResponse|RedirectResponse {
        $campaignStatus = $this->management->update(
            $request,
            $campaignStatus
        );

        if ($request->wantsJson()) {
            return response()->json($campaignStatus);
        }

        return redirect()
            ->route(
                'campaign-statuses.show',
                $campaignStatus->id
            )
            ->with(
                'success',
                'Campaign status updated.'
            );
    }

    /**
     * Soft delete a campaign status.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        CampaignStatus $campaignStatus
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $campaignStatus
        );

        $this->management->destroy(
            $campaignStatus,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('campaign-statuses.index')
            ->with(
                'success',
                'Campaign status deleted.'
            );
    }

    /**
     * Restore a soft-deleted campaign status.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $campaignStatus = CampaignStatus::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $campaignStatus
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('campaign-statuses.index')
            ->with(
                'success',
                'Campaign status restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted campaign status.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $campaignStatus = CampaignStatus::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $campaignStatus
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('campaign-statuses.index')
            ->with(
                'success',
                'Campaign status permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple campaign statuses.
     *
     * Authorises each campaign status individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            CampaignStatus::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (CampaignStatus $campaignStatus) => $this->authorize('delete', $campaignStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('campaign-statuses.index')
            ->with(
                'success',
                count($result['deleted']).' campaign statuses deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted campaign statuses.
     *
     * Authorises each campaign status individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            CampaignStatus::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (CampaignStatus $campaignStatus) => $this->authorize('restore', $campaignStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('campaign-statuses.index')
            ->with(
                'success',
                count($result['restored']).' campaign statuses restored.'
            );
    }

    /**
     * Import campaign statuses from an uploaded CSV file.
     *
     * Authorisation is handled by ImportCampaignStatusRequest::authorize().
     */
    public function import(ImportCampaignStatusRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('campaign-statuses.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export campaign statuses matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            CampaignStatus::class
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
     * Authorisation is handled by ImportCampaignStatusRequest::authorize().
     */
    public function importPreview(ImportCampaignStatusRequest $request): JsonResponse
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
            CampaignStatus::class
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
