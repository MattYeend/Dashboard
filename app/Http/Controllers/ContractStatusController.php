<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\ContractStatuses\ImportContractStatusRequest;
use App\Http\Requests\ContractStatuses\StoreContractStatusRequest;
use App\Http\Requests\ContractStatuses\UpdateContractStatusRequest;
use App\Models\ContractStatus;
use App\Services\ContractStatuses\ManagementService;
use App\Services\ContractStatuses\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContractStatusController extends Controller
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
        $this->authorize('viewAny', ContractStatus::class);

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

        return Inertia::render('ContractStatuses/Index', $data);
    }

    /**
     * Show the form for creating a new contract status.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize('create', ContractStatus::class);

        return Inertia::render('ContractStatuses/Create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreContractStatusRequest.
     */
    public function store(StoreContractStatusRequest $request): JsonResponse|RedirectResponse
    {
        $contractStatus = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($contractStatus, 201);
        }

        return redirect()
            ->route('contract-statuses.show', $contractStatus->id)
            ->with('success', 'Contract status created.');
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        ContractStatus $contractStatus,
        Request $request
    ): Response {
        $this->authorize('view', $contractStatus);

        $data = $this->query->getById(
            $request->user(),
            $contractStatus
        );

        return Inertia::render('ContractStatuses/Show', $data);
    }

    /**
     * Show the form for editing an existing contract status.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        ContractStatus $contractStatus,
        Request $request
    ): Response {
        $this->authorize('update', $contractStatus);

        $data = $this->query->getById(
            $request->user(),
            $contractStatus
        );

        return Inertia::render('ContractStatuses/Edit', $data);
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateContractStatusRequest.
     */
    public function update(
        UpdateContractStatusRequest $request,
        ContractStatus $contractStatus
    ): JsonResponse|RedirectResponse {
        $contractStatus = $this->management->update($request, $contractStatus);

        if ($request->wantsJson()) {
            return response()->json($contractStatus);
        }

        return redirect()
            ->route('contract-statuses.show', $contractStatus->id)
            ->with('success', 'Contract status updated.');
    }

    /**
     * Soft delete a contract status.
     *
     * Authorises via the 'delete' policy before proceeding.
     *
     * System statuses are refused by the policy and again by the deleter service.
     */
    public function destroy(
        Request $request,
        ContractStatus $contractStatus
    ): JsonResponse|RedirectResponse {
        $this->authorize('delete', $contractStatus);

        $this->management->destroy($contractStatus, $request->user());

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('contract-statuses.index')
            ->with('success', 'Contract status deleted.');
    }

    /**
     * Restore a soft-deleted contract status.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $contractStatus = ContractStatus::onlyTrashed()->findOrFail($id);

        $this->authorize('restore', $contractStatus);

        $this->management->restore($id, $request->user());

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('contract-statuses.index')
            ->with('success', 'Contract status restored.');
    }

    /**
     * Permanently delete a soft-deleted contract status.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $contractStatus = ContractStatus::onlyTrashed()->findOrFail($id);

        $this->authorize('forceDelete', $contractStatus);

        $this->management->forceDelete($id, $request->user());

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('contract-statuses.index')
            ->with('success', 'Contract status permanently deleted.');
    }

    /**
     * Bulk soft-delete multiple contract statuses.
     *
     * Authorises each contract status individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize('bulkDelete', ContractStatus::class);

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (ContractStatus $contractStatus) => $this->authorize('delete', $contractStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('contract-statuses.index')
            ->with('success', count($result['deleted']).' contract statuses deleted.');
    }

    /**
     * Bulk restore multiple soft-deleted contract statuses.
     *
     * Authorises each contract status individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize('bulkRestore', ContractStatus::class);

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (ContractStatus $contractStatus) => $this->authorize('restore', $contractStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('contract-statuses.index')
            ->with('success', count($result['restored']).' contract statuses restored.');
    }

    /**
     * Import contract statuses from an uploaded CSV in one step.
     *
     * Validation and authorisation are handled upstream by
     * ImportContractStatusRequest.
     */
    public function import(ImportContractStatusRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('contract-statuses.index')
            ->with('import_result', $result);
    }

    /**
     * Export contract statuses matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize('export', ContractStatus::class);

        return $this->management->export(
            $request->only([
                'search',
                'trashed',
            ]),
            $request->user()
        );
    }

    /**
     * Parse and validate an uploaded CSV, returning a per-row preview
     * without persisting anything.
     *
     * Authorisation is handled by ImportContractStatusRequest::authorize().
     */
    public function importPreview(ImportContractStatusRequest $request): JsonResponse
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
        $this->authorize('import', ContractStatus::class);

        $request->validate([
            'token' => ['required', 'uuid'],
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

        return response()->json($result);
    }
}
