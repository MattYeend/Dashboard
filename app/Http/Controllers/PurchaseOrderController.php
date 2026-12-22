<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\PurchaseOrders\ImportPurchaseOrderRequest;
use App\Http\Requests\PurchaseOrders\StorePurchaseOrderRequest;
use App\Http\Requests\PurchaseOrders\UpdatePurchaseOrderRequest;
use App\Models\PurchaseOrder;
use App\Services\PurchaseOrders\FormatterService;
use App\Services\PurchaseOrders\ManagementService;
use App\Services\PurchaseOrders\QueryService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Actions\PurchaseOrders\CancelPurchaseOrder;
use App\Actions\PurchaseOrders\ReceiveItems;
use App\Actions\PurchaseOrders\SendPurchaseOrder;
use App\Http\Requests\PurchaseOrders\ReceivePurchaseOrderItemsRequest;
use App\Services\PurchaseOrders\ActiveCheckerService;

class PurchaseOrderController extends Controller
{
    use AuthorizesRequests;

    /**
     * Inject the required services into the controller.
     */
    public function __construct(
        protected readonly ManagementService $management,
        protected readonly QueryService $query,
        protected readonly FormatterService $formatter,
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
            PurchaseOrder::class
        );

        $data = $this->query->getPaginated(
            $request->user(),
            $this->filters(
                $request,
                [
                    'search',
                    'status_id',
                    'sort_by',
                    'sort_direction',
                    'trashed',
                    'per_page',
                ]
            )
        );

        return Inertia::render(
            'PurchaseOrders/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new purchase order.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            PurchaseOrder::class
        );

        return Inertia::render(
            'PurchaseOrders/Create',
            $this->query->getFormData()
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StorePurchaseOrderRequest.
     */
    public function store(StorePurchaseOrderRequest $request): JsonResponse|RedirectResponse
    {
        $purchaseOrder = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json(
                $this->formatter->format($purchaseOrder),
                201
            );
        }

        return redirect()
            ->route(
                'purchase-orders.show',
                $purchaseOrder->id
            )
            ->with(
                'success',
                'Purchase order created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        PurchaseOrder $purchaseOrder,
        Request $request,
        ActiveCheckerService $activeChecker
    ): Response {
        $this->authorize(
            'view',
            $purchaseOrder
        );

        $user = $request->user();

        $data = array_merge(
            $this->query->getById($user, $purchaseOrder),
            ['canEdit' => $this->management->canEdit($user, $purchaseOrder)],
        );

        $purchaseOrder->load([
            'status',
            'supplier:id,name',
            'items:id,purchase_order_id,description,quantity,quantity_received,unit_price,line_total',
        ]);

        // Explicit fields only: internal notes and supplier contact data are not sent here.
        $data['order'] = $purchaseOrder->only([
            'id', 'po_number', 'subtotal', 'discount_amount', 'tax_amount',
            'total_amount', 'terms', 'status', 'supplier', 'items',
        ]);

        $data['workflow'] = [
            'can_send' => $user->can('send', $purchaseOrder) && $activeChecker->isSendable($purchaseOrder),
            'can_receive' => $user->can('receive', $purchaseOrder) && $activeChecker->isReceivable($purchaseOrder),
            'can_cancel' => $user->can('cancel', $purchaseOrder) && $activeChecker->isCancellable($purchaseOrder),
        ];

        return Inertia::render(
            'PurchaseOrders/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing purchase order.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        PurchaseOrder $purchaseOrder,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $purchaseOrder
        );

        $this->management->assertEditable($purchaseOrder);

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $purchaseOrder
            ),
            $this->query->getFormData(),
        );

        return Inertia::render(
            'PurchaseOrders/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdatePurchaseOrderRequest.
     */
    public function update(
        UpdatePurchaseOrderRequest $request,
        PurchaseOrder $purchaseOrder
    ): JsonResponse|RedirectResponse {
        $purchaseOrder = $this->management->update(
            $request,
            $purchaseOrder
        );

        if ($request->wantsJson()) {
            return response()->json(
                $this->formatter->format($purchaseOrder)
            );
        }

        return redirect()
            ->route(
                'purchase-orders.show',
                $purchaseOrder->id
            )
            ->with(
                'success',
                'Purchase order updated.'
            );
    }

    /**
     * Soft delete a purchase order.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        PurchaseOrder $purchaseOrder
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $purchaseOrder
        );

        $this->management->destroy(
            $purchaseOrder,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('purchase-orders.index')
            ->with(
                'success',
                'Purchase order deleted.'
            );
    }

    /**
     * Restore a soft-deleted purchase order.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default. The tenant scope still applies.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $purchaseOrder = PurchaseOrder::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $purchaseOrder
        );

        $this->management->restore(
            $purchaseOrder,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('purchase-orders.index')
            ->with(
                'success',
                'Purchase order restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted purchase order.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $purchaseOrder = PurchaseOrder::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $purchaseOrder
        );

        $this->management->forceDelete(
            $purchaseOrder,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('purchase-orders.index')
            ->with(
                'success',
                'Purchase order permanently deleted.'
            );
    }

    /**
     * Send a purchase order to its supplier.
     *
     * Authorises via the 'send' policy before proceeding.
     */
    public function send(
        Request $request,
        PurchaseOrder $purchaseOrder,
        SendPurchaseOrder $action
    ): JsonResponse|RedirectResponse {
        $this->authorize('send', $purchaseOrder);

        $order = $action->handle($purchaseOrder, $request->user());

        return $this->workflowResponse($request, $order, 'Purchase order sent.');
    }

    /**
     * Receive goods against a purchase order.
     *
     * Validation and authorisation are handled upstream by
     * ReceivePurchaseOrderItemsRequest.
     */
    public function receive(
        ReceivePurchaseOrderItemsRequest $request,
        PurchaseOrder $purchaseOrder,
        ReceiveItems $action
    ): JsonResponse|RedirectResponse {
        $order = $action->handle($purchaseOrder, $request->validated('items'), $request->user());

        return $this->workflowResponse($request, $order, 'Goods received.');
    }

    /**
     * Cancel a purchase order.
     *
     * Authorises via the 'cancel' policy before proceeding.
     */
    public function cancel(
        Request $request,
        PurchaseOrder $purchaseOrder,
        CancelPurchaseOrder $action
    ): JsonResponse|RedirectResponse {
        $this->authorize('cancel', $purchaseOrder);

        $order = $action->handle($purchaseOrder, $request->user());

        return $this->workflowResponse($request, $order, 'Purchase order cancelled.');
    }

    /**
     * Build the response for a workflow action: JSON when requested,
     * otherwise a redirect back with a success message.
     */
    private function workflowResponse(Request $request, PurchaseOrder $order, string $message): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return response()->json($this->formatter->format($order));
        }

        return back()->with('success', $message);
    }

    /**
     * Bulk soft-delete multiple purchase-orders.
     *
     * Authorises each purchase order individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            PurchaseOrder::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (PurchaseOrder $purchaseOrder) => $this->authorize('delete', $purchaseOrder)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('purchase-orders.index')
            ->with(
                'success',
                count($result['deleted']).' purchase orders deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted purchase-orders.
     *
     * Authorises each purchase order individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            PurchaseOrder::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (PurchaseOrder $purchaseOrder) => $this->authorize('restore', $purchaseOrder)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('purchase-orders.index')
            ->with(
                'success',
                count($result['restored']).' purchase orders restored.'
            );
    }

    /**
     * Export purchase orders matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): StreamedResponse
    {
        $this->authorize(
            'export',
            PurchaseOrder::class
        );

        return $this->management->export(
            $this->filters(
                $request,
                [
                    'search',
                    'status_id',
                    'trashed',
                ]
            ),
            $request->user()
        );
    }

    /**
     * Parse and validate an uploaded CSV, returning a per-row preview
     * without persisting anything.
     *
     * Authorisation is handled by ImportPurchaseOrderRequest::authorize().
     */
    public function importPreview(ImportPurchaseOrderRequest $request): JsonResponse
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
            PurchaseOrder::class
        );

        $validated = $request->validate([
            'token' => [
                'required',
                'uuid',
            ],
        ]);

        try {
            $result = $this->management->importer()->commit(
                $validated['token'],
                $request->user()->id
            );
        } catch (QueryException $e) {
            // QueryException is a RuntimeException: never echo SQL to the client.
            throw $e;
        } catch (RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()
            ->json($result);
    }

    /**
     * Read the allowed query filters, discarding anything that is not a string.
     *
     * @param  array<int, string>  $keys
     * @return array<string, string>
     */
    private function filters(
        Request $request,
        array $keys
    ): array {
        return array_filter(
            $request->only($keys),
            'is_string'
        );
    }
}
