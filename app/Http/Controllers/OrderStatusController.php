<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\OrderStatuses\ImportOrderStatusRequest;
use App\Http\Requests\OrderStatuses\StoreOrderStatusRequest;
use App\Http\Requests\OrderStatuses\UpdateOrderStatusRequest;
use App\Models\OrderStatus;
use App\Services\OrderStatuses\ManagementService;
use App\Services\OrderStatuses\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderStatusController extends Controller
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
            OrderStatus::class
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
            'OrderStatuses/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new order status.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            OrderStatus::class
        );

        return Inertia::render('OrderStatuses/Create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreOrderStatusRequest.
     */
    public function store(StoreOrderStatusRequest $request): JsonResponse|RedirectResponse
    {
        $orderStatus = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($orderStatus, 201);
        }

        return redirect()
            ->route(
                'order-statuses.show',
                $orderStatus->id
            )
            ->with(
                'success',
                'Order status created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        OrderStatus $orderStatus,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $orderStatus
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $orderStatus
            ),
            ['canEdit' => $request->user()->can('update', $orderStatus)],
        );

        return Inertia::render(
            'OrderStatuses/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing order status.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        OrderStatus $orderStatus,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $orderStatus
        );

        $data = $this->query->getById(
            $request->user(),
            $orderStatus
        );

        return Inertia::render(
            'OrderStatuses/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateOrderStatusRequest.
     */
    public function update(
        UpdateOrderStatusRequest $request,
        OrderStatus $orderStatus
    ): JsonResponse|RedirectResponse {
        $orderStatus = $this->management->update(
            $request,
            $orderStatus
        );

        if ($request->wantsJson()) {
            return response()->json($orderStatus);
        }

        return redirect()
            ->route(
                'order-statuses.show',
                $orderStatus->id
            )
            ->with(
                'success',
                'Order status updated.'
            );
    }

    /**
     * Soft delete an order status.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        OrderStatus $orderStatus
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $orderStatus
        );

        $this->management->destroy(
            $orderStatus,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('order-statuses.index')
            ->with(
                'success',
                'Order status deleted.'
            );
    }

    /**
     * Restore a soft-deleted order status.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $orderStatus = OrderStatus::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $orderStatus
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('order-statuses.index')
            ->with(
                'success',
                'Order status restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted order status.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $orderStatus = OrderStatus::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $orderStatus
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('order-statuses.index')
            ->with(
                'success',
                'Order status permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple order statuses.
     *
     * Authorises each order status individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            OrderStatus::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (OrderStatus $orderStatus) => $this->authorize('delete', $orderStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('order-statuses.index')
            ->with(
                'success',
                count($result['deleted']).' order statuses deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted order statuses.
     *
     * Authorises each order status individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            OrderStatus::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (OrderStatus $orderStatus) => $this->authorize('restore', $orderStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('order-statuses.index')
            ->with(
                'success',
                count($result['restored']).' order statuses restored.'
            );
    }

    /**
     * Import order statuses from an uploaded CSV file.
     *
     * Authorisation is handled by ImportOrderStatusRequest::authorize().
     */
    public function import(ImportOrderStatusRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('order-statuses.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export order statuses matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            OrderStatus::class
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
     * Authorisation is handled by ImportOrderStatusRequest::authorize().
     */
    public function importPreview(ImportOrderStatusRequest $request): JsonResponse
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
            OrderStatus::class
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
