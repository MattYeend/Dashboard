<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\PurchaseOrderStatuses\ImportPurchaseOrderStatusRequest;
use App\Http\Requests\PurchaseOrderStatuses\StorePurchaseOrderStatusRequest;
use App\Http\Requests\PurchaseOrderStatuses\UpdatePurchaseOrderStatusRequest;
use App\Models\PurchaseOrderStatus;
use App\Services\PurchaseOrderStatuses\ManagementService;
use App\Services\PurchaseOrderStatuses\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PurchaseOrderStatusController extends Controller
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
            PurchaseOrderStatus::class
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
            'PurchaseOrderStatuses/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new purchase order status.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            PurchaseOrderStatus::class
        );

        return Inertia::render('PurchaseOrderStatuses/Create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StorePurchaseOrderStatusRequest.
     */
    public function store(StorePurchaseOrderStatusRequest $request): JsonResponse|RedirectResponse
    {
        $purchaseOrderStatus = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($purchaseOrderStatus, 201);
        }

        return redirect()
            ->route(
                'purchase-order-statuses.show',
                $purchaseOrderStatus->id
            )
            ->with(
                'success',
                'Purchase order status created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        PurchaseOrderStatus $purchaseOrderStatus,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $purchaseOrderStatus
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $purchaseOrderStatus
            ),
            ['canEdit' => $request->user()->can('update', $purchaseOrderStatus)],
        );

        return Inertia::render(
            'PurchaseOrderStatuses/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing purchase order status.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        PurchaseOrderStatus $purchaseOrderStatus,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $purchaseOrderStatus
        );

        $data = $this->query->getById(
            $request->user(),
            $purchaseOrderStatus
        );

        return Inertia::render(
            'PurchaseOrderStatuses/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdatePurchaseOrderStatusRequest.
     */
    public function update(
        UpdatePurchaseOrderStatusRequest $request,
        PurchaseOrderStatus $purchaseOrderStatus
    ): JsonResponse|RedirectResponse {
        $purchaseOrderStatus = $this->management->update(
            $request,
            $purchaseOrderStatus
        );

        if ($request->wantsJson()) {
            return response()->json($purchaseOrderStatus);
        }

        return redirect()
            ->route(
                'purchase-order-statuses.show',
                $purchaseOrderStatus->id
            )
            ->with(
                'success',
                'Purchase order status updated.'
            );
    }

    /**
     * Soft delete a purchase order status.
     *
     * Authorises via the 'delete' policy before proceeding.
     *
     * System statuses are refused by the policy and again by the deleter service.
     */
    public function destroy(
        Request $request,
        PurchaseOrderStatus $purchaseOrderStatus
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $purchaseOrderStatus
        );

        $this->management->destroy(
            $purchaseOrderStatus,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('purchase-order-statuses.index')
            ->with(
                'success',
                'Purchase order status deleted.'
            );
    }

    /**
     * Restore a soft-deleted purchase order status.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $purchaseOrderStatus = PurchaseOrderStatus::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $purchaseOrderStatus
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('purchase-order-statuses.index')
            ->with(
                'success',
                'Purchase order status restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted purchase order status.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $purchaseOrderStatus = PurchaseOrderStatus::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $purchaseOrderStatus
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('purchase-order-statuses.index')
            ->with(
                'success',
                'Purchase order status permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple purchase order statuses.
     *
     * Authorises each purchase order status individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            PurchaseOrderStatus::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (PurchaseOrderStatus $purchaseOrderStatus) => $this->authorize('delete', $purchaseOrderStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('purchase-order-statuses.index')
            ->with(
                'success',
                count($result['deleted']).' purchase order statuses deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted purchase order statuses.
     *
     * Authorises each purchase order status individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            PurchaseOrderStatus::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (PurchaseOrderStatus $purchaseOrderStatus) => $this->authorize('restore', $purchaseOrderStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('purchase-order-statuses.index')
            ->with(
                'success',
                count($result['restored']).' purchase order statuses restored.'
            );
    }

    /**
     * Import purchase order statuses from an uploaded CSV file.
     *
     * Authorisation is handled by ImportPurchaseOrderStatusRequest::authorize().
     */
    public function import(ImportPurchaseOrderStatusRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('purchase-order-statuses.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export purchase order statuses matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            PurchaseOrderStatus::class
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
     * Authorisation is handled by ImportPurchaseOrderStatusRequest::authorize().
     */
    public function importPreview(ImportPurchaseOrderStatusRequest $request): JsonResponse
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
            PurchaseOrderStatus::class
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
