<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Contracts\ImportContractRequest;
use App\Http\Requests\Contracts\StoreContractRequest;
use App\Http\Requests\Contracts\UpdateContractRequest;
use App\Models\Contract;
use App\Services\Contracts\ContractableTypeRegistryService;
use App\Services\Contracts\ManagementService;
use App\Services\Contracts\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContractController extends Controller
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
        $this->authorize('viewAny', Contract::class);

        $data = $this->query->getPaginated(
            $request->user(),
            $request->only([
                'search',
                'status_id',
                'owner_id',
                'contractable_type',
                'sort_by',
                'sort_direction',
                'trashed',
                'per_page',
            ])
        );

        return Inertia::render('Contracts/Index', $data);
    }

    /**
     * Party options for the Create and Edit forms. Anyone who can create or
     * edit contracts may read them; the lists are tenant scoped.
     */
    public function contractableOptions(
        Request $request,
        string $type,
        ContractableTypeRegistryService $registry
    ): JsonResponse {
        abort_unless(
            $request->user()->can('create', Contract::class) || $request->user()->can('edit contract'),
            403
        );

        abort_unless($registry->modelClassForKey($type) !== null, 404);

        return response()->json($registry->optionsFor($type));
    }

    /**
     * Show the form for creating a new contract.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize('create', Contract::class);

        return Inertia::render(
            'Contracts/Create',
            $this->query->getFormData()
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreContractRequest.
     */
    public function store(StoreContractRequest $request): JsonResponse|RedirectResponse
    {
        $contract = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($contract, 201);
        }

        return redirect()
            ->route('contracts.show', $contract->id)
            ->with('success', 'Contract created.');
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        Contract $contract,
        Request $request
    ): Response {
        $this->authorize('view', $contract);

        return Inertia::render(
            'Contracts/Show',
            $this->query->getById(
                $request->user(),
                $contract
            )
        );
    }

    /**
     * Show the form for editing an existing contract.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        Contract $contract,
        Request $request
    ): Response {
        $this->authorize('update', $contract);

        $this->management->assertEditable($contract);

        $data = $this->query->getById($request->user(), $contract);

        return Inertia::render('Contracts/Edit', $data);
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateContractRequest.
     */
    public function update(
        UpdateContractRequest $request,
        Contract $contract
    ): JsonResponse|RedirectResponse {
        $contract = $this->management->update($request, $contract);

        if ($request->wantsJson()) {
            return response()->json($contract);
        }

        return redirect()
            ->route('contracts.show', $contract->id)
            ->with('success', 'Contract updated.');
    }

    /**
     * Soft delete a contract.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        Contract $contract
    ): JsonResponse|RedirectResponse {
        $this->authorize('delete', $contract);

        $this->management->destroy($contract, $request->user());

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('contracts.index')
            ->with('success', 'Contract deleted.');
    }

    /**
     * Restore a soft-deleted contract.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $contract = Contract::onlyTrashed()->findOrFail($id);

        $this->authorize('restore', $contract);

        $this->management->restore($id, $request->user());

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('contracts.index')
            ->with('success', 'Contract restored.');
    }

    /**
     * Permanently delete a soft-deleted contract.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $contract = Contract::onlyTrashed()->findOrFail($id);

        $this->authorize('forceDelete', $contract);

        $this->management->forceDelete($id, $request->user());

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('contracts.index')
            ->with('success', 'Contract permanently deleted.');
    }

    /**
     * Bulk soft-delete multiple contracts.
     *
     * Authorises each contract individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize('bulkDelete', Contract::class);

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Contract $contract) => $this->authorize('delete', $contract)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('contracts.index')
            ->with('success', count($result['deleted']).' contracts deleted.');
    }

    /**
     * Bulk restore multiple soft-deleted contracts.
     *
     * Authorises each contract individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize('bulkRestore', Contract::class);

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Contract $contract) => $this->authorize('restore', $contract)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('contracts.index')
            ->with('success', count($result['restored']).' contracts restored.');
    }

    /**
     * Import contracts from an uploaded CSV in one step.
     *
     * Validation and authorisation are handled upstream by
     * ImportContractRequest.
     */
    public function import(ImportContractRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('contracts.index')
            ->with('import_result', $result);
    }

    /**
     * Export contracts matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize('export', Contract::class);

        return $this->management->export(
            $request->only([
                'search',
                'status_id',
                'owner_id',
                'contractable_type',
                'trashed',
            ]),
            $request->user()
        );
    }

    /**
     * Parse and validate an uploaded CSV, returning a per-row preview
     * without persisting anything.
     *
     * Authorisation is handled by ImportContractRequest::authorize().
     */
    public function importPreview(ImportContractRequest $request): JsonResponse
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
        $this->authorize('import', Contract::class);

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
