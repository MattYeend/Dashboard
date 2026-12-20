<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\PurchaseOrderItems\ImportPurchaseOrderItemRequest;
use App\Http\Requests\PurchaseOrderItems\StorePurchaseOrderItemRequest;
use App\Http\Requests\PurchaseOrderItems\UpdatePurchaseOrderItemRequest;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Services\PurchaseOrderItems\ManagementService;
use App\Services\PurchaseOrderItems\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PurchaseOrderItemController extends Controller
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
     * Display a listing of the purchase order's items.
     *
     * Authorises via the parent's 'view' policy and the 'viewAny' policy
     * before returning data.
     */
    public function index(
        PurchaseOrder $purchaseOrder,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $purchaseOrder
        );

        $this->authorize(
            'viewAny',
            PurchaseOrderItem::class
        );

        $data = $this->query->getPaginated(
            $request->user(),
            $purchaseOrder,
            $request->only([
                'search',
                'product_id',
                'sort_by',
                'sort_direction',
                'trashed',
                'per_page',
            ])
        );

        return Inertia::render(
            'PurchaseOrderItems/Index',
            $data
        );
    }

    /**
     * Show the form for adding an item to the purchase order.
     *
     * Authorises via the parent's 'view' policy and the 'create' policy
     * before rendering.
     */
    public function create(PurchaseOrder $purchaseOrder): Response
    {
        $this->authorize(
            'view',
            $purchaseOrder
        );

        $this->authorize(
            'create',
            PurchaseOrderItem::class
        );

        return Inertia::render(
            'PurchaseOrderItems/Create',
            $this->query->getFormData($purchaseOrder)
        );
    }

    /**
     * Store a newly created purchase order item.
     *
     * Validation and item authorisation are handled upstream by
     * StorePurchaseOrderItemRequest. The parent's 'view' policy is checked here.
     */
    public function store(
        StorePurchaseOrderItemRequest $request,
        PurchaseOrder $purchaseOrder
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'view',
            $purchaseOrder
        );

        $item = $this->management->store(
            $request,
            $purchaseOrder
        );

        if ($request->wantsJson()) {
            return response()->json($item, 201);
        }

        return redirect()
            ->route(
                'purchase-orders.purchase-order-items.show',
                [$purchaseOrder->id, $item->id]
            )
            ->with(
                'success',
                'Purchase order item created.'
            );
    }

    /**
     * Display the specified purchase order item.
     *
     * Authorises via the 'view' policy before rendering. The item must
     * belong to the purchase order in the URL.
     */
    public function show(
        PurchaseOrder $purchaseOrder,
        PurchaseOrderItem $purchaseOrderItem,
        Request $request
    ): Response {
        $this->assertBelongsToPurchaseOrder(
            $purchaseOrder,
            $purchaseOrderItem
        );

        $this->authorize(
            'view',
            $purchaseOrder
        );

        $this->authorize(
            'view',
            $purchaseOrderItem
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $purchaseOrder,
                $purchaseOrderItem
            ),
            ['canEdit' => $request->user()->can('update', $purchaseOrderItem)],
        );

        return Inertia::render(
            'PurchaseOrderItems/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing purchase order item.
     *
     * Authorises via the 'update' policy before rendering. The item must
     * belong to the purchase order in the URL.
     */
    public function edit(
        PurchaseOrder $purchaseOrder,
        PurchaseOrderItem $purchaseOrderItem,
        Request $request
    ): Response {
        $this->assertBelongsToPurchaseOrder(
            $purchaseOrder,
            $purchaseOrderItem
        );

        $this->authorize(
            'view',
            $purchaseOrder
        );

        $this->authorize(
            'update',
            $purchaseOrderItem
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $purchaseOrder,
                $purchaseOrderItem
            ),
            $this->query->getFormData($purchaseOrder),
        );

        return Inertia::render(
            'PurchaseOrderItems/Edit',
            $data
        );
    }

    /**
     * Update the specified purchase order item.
     *
     * Validation and item authorisation are handled upstream by
     * UpdatePurchaseOrderItemRequest. The item must belong to the purchase
     * order in the URL.
     */
    public function update(
        UpdatePurchaseOrderItemRequest $request,
        PurchaseOrder $purchaseOrder,
        PurchaseOrderItem $purchaseOrderItem
    ): JsonResponse|RedirectResponse {
        $this->assertBelongsToPurchaseOrder(
            $purchaseOrder,
            $purchaseOrderItem
        );

        $this->authorize(
            'view',
            $purchaseOrder
        );

        $item = $this->management->update(
            $request,
            $purchaseOrderItem
        );

        if ($request->wantsJson()) {
            return response()->json($item);
        }

        return redirect()
            ->route(
                'purchase-orders.purchase-order-items.show',
                [$purchaseOrder->id, $item->id]
            )
            ->with(
                'success',
                'Purchase order item updated.'
            );
    }

    /**
     * Soft delete a purchase order item.
     *
     * Authorises via the 'delete' policy before proceeding. The item must
     * belong to the purchase order in the URL.
     */
    public function destroy(
        Request $request,
        PurchaseOrder $purchaseOrder,
        PurchaseOrderItem $purchaseOrderItem
    ): JsonResponse|RedirectResponse {
        $this->assertBelongsToPurchaseOrder(
            $purchaseOrder,
            $purchaseOrderItem
        );

        $this->authorize(
            'view',
            $purchaseOrder
        );

        $this->authorize(
            'delete',
            $purchaseOrderItem
        );

        $this->management->destroy(
            $purchaseOrderItem,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route(
                'purchase-orders.purchase-order-items.index',
                $purchaseOrder->id
            )
            ->with(
                'success',
                'Purchase order item deleted.'
            );
    }

    /**
     * Restore a soft-deleted purchase order item.
     *
     * Route model binding excludes trashed records, so the item is resolved
     * manually through the parent purchase order.
     *
     * Authorises via the 'restore' policy before proceeding.
     */
    public function restore(
        PurchaseOrder $purchaseOrder,
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'view',
            $purchaseOrder
        );

        $item = $purchaseOrder->purchaseOrderItems()->onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $item
        );

        $this->management->restore(
            $item,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route(
                'purchase-orders.purchase-order-items.index',
                $purchaseOrder->id
            )
            ->with(
                'success',
                'Purchase order item restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted purchase order item.
     *
     * Only records that are already soft-deleted can be force deleted.
     *
     * Authorises via the 'forceDelete' policy before proceeding.
     */
    public function forceDelete(
        PurchaseOrder $purchaseOrder,
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'view',
            $purchaseOrder
        );

        $item = $purchaseOrder->purchaseOrderItems()->onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $item
        );

        $this->management->forceDelete(
            $item,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route(
                'purchase-orders.purchase-order-items.index',
                $purchaseOrder->id
            )
            ->with(
                'success',
                'Purchase order item permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple purchase order items.
     *
     * Authorises each item individually via the 'delete' policy.
     */
    public function bulkDelete(
        PurchaseOrder $purchaseOrder,
        BulkIdsRequest $request
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'view',
            $purchaseOrder
        );

        $this->authorize(
            'bulkDelete',
            PurchaseOrderItem::class
        );

        $result = $this->management->bulkDelete(
            $purchaseOrder,
            $request->validated('ids'),
            $request->user(),
            fn (PurchaseOrderItem $item) => $this->authorize('delete', $item)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route(
                'purchase-orders.purchase-order-items.index',
                $purchaseOrder->id
            )
            ->with(
                'success',
                count($result['deleted']).' purchase order items deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted purchase order items.
     *
     * Authorises each item individually via the 'restore' policy.
     */
    public function bulkRestore(
        PurchaseOrder $purchaseOrder,
        BulkIdsRequest $request
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'view',
            $purchaseOrder
        );

        $this->authorize(
            'bulkRestore',
            PurchaseOrderItem::class
        );

        $result = $this->management->bulkRestore(
            $purchaseOrder,
            $request->validated('ids'),
            $request->user(),
            fn (PurchaseOrderItem $item) => $this->authorize('restore', $item)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route(
                'purchase-orders.purchase-order-items.index',
                $purchaseOrder->id
            )
            ->with(
                'success',
                count($result['restored']).' purchase order items restored.'
            );
    }

    /**
     * Import purchase order items from an uploaded CSV file.
     *
     * Authorisation is handled by ImportPurchaseOrderItemRequest::authorize().
     */
    public function import(
        ImportPurchaseOrderItemRequest $request,
        PurchaseOrder $purchaseOrder
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'view',
            $purchaseOrder
        );

        $result = $this->management->import(
            $request,
            $purchaseOrder
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route(
                'purchase-orders.purchase-order-items.index',
                $purchaseOrder->id
            )
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export the purchase order's items as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(
        PurchaseOrder $purchaseOrder,
        Request $request
    ): StreamedResponse {
        $this->authorize(
            'view',
            $purchaseOrder
        );

        $this->authorize(
            'export',
            PurchaseOrderItem::class
        );

        return $this->management->export(
            $request->user(),
            $purchaseOrder,
            $request->only([
                'search',
                'trashed',
            ])
        );
    }

    /**
     * Parse and validate an uploaded CSV against the purchase order,
     * returning a per-row preview without persisting anything.
     *
     * Authorisation is handled by ImportPurchaseOrderItemRequest::authorize().
     */
    public function importPreview(
        ImportPurchaseOrderItemRequest $request,
        PurchaseOrder $purchaseOrder
    ): JsonResponse {
        $this->authorize(
            'view',
            $purchaseOrder
        );

        $importer = $this->management->importer($purchaseOrder);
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
     * Commit a previously previewed import into the purchase order.
     *
     * Authorises via the 'import' policy before proceeding.
     */
    public function importCommit(
        Request $request,
        PurchaseOrder $purchaseOrder
    ): JsonResponse {
        $this->authorize(
            'view',
            $purchaseOrder
        );

        $this->authorize(
            'import',
            PurchaseOrderItem::class
        );

        $request->validate([
            'token' => [
                'required',
                'uuid',
            ],
        ]);

        try {
            $result = $this->management->importer($purchaseOrder)->commit(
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
     * Abort with a 404 when the item does not belong to the purchase order
     * in the URL.
     *
     * Guards against reading or changing another purchase order's item by
     * pairing a permitted purchase order ID with a foreign item ID.
     */
    private function assertBelongsToPurchaseOrder(
        PurchaseOrder $purchaseOrder,
        PurchaseOrderItem $purchaseOrderItem
    ): void {
        abort_unless(
            $purchaseOrderItem->purchase_order_id === $purchaseOrder->id,
            404
        );
    }
}
