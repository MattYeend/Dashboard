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
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $purchaseOrder
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $purchaseOrder
            ),
            ['canEdit' => $this->management->canEdit($request->user(), $purchaseOrder)],
        );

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
