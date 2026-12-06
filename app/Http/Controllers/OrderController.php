<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Orders\ImportOrderRequest;
use App\Http\Requests\Orders\StoreOrderRequest;
use App\Http\Requests\Orders\UpdateOrderRequest;
use App\Models\Activity;
use App\Models\Order;
use App\Services\Activities\PolicyAuthorisationService as ActivityPolicyAuthorisationService;
use App\Services\Orders\ManagementService;
use App\Services\Orders\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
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
            Order::class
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
            'Orders/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new order.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            Order::class
        );

        return Inertia::render(
            'Orders/Create',
            $this->query->getFormData()
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreOrderRequest.
     */
    public function store(StoreOrderRequest $request): JsonResponse|RedirectResponse
    {
        $order = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($order, 201);
        }

        return redirect()
            ->route(
                'orders.show',
                $order->id
            )
            ->with(
                'success',
                'Order created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        Order $order,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $order
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $order
            ),
            [
                'canEdit' => $request->user()->can('update', $order),
                'activity_permissions_meta' => [
                    'can_create' => $request->user()->can('create', Activity::class),
                    'can_export' => app(ActivityPolicyAuthorisationService::class)
                        ->canExport($request->user(), $order->id),
                ],
            ],
        );

        return Inertia::render(
            'Orders/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing order.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        Order $order,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $order
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $order
            ),
            $this->query->getFormData(),
        );

        return Inertia::render(
            'Orders/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateOrderRequest.
     */
    public function update(
        UpdateOrderRequest $request,
        Order $order
    ): JsonResponse|RedirectResponse {
        $order = $this->management->update(
            $request,
            $order
        );

        if ($request->wantsJson()) {
            return response()->json($order);
        }

        return redirect()
            ->route(
                'orders.show',
                $order->id
            )
            ->with(
                'success',
                'Order updated.'
            );
    }

    /**
     * Soft delete an order.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        Order $order
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $order
        );

        $this->management->destroy(
            $order,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('orders.index')
            ->with(
                'success',
                'Order deleted.'
            );
    }

    /**
     * Restore a soft-deleted order.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $order = Order::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $order
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('orders.index')
            ->with(
                'success',
                'Order restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted order.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $order = Order::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $order
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('orders.index')
            ->with(
                'success',
                'Order permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple orders.
     *
     * Authorises each order individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            Order::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Order $order) => $this->authorize('delete', $order)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('orders.index')
            ->with(
                'success',
                count($result['deleted']).' orders deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted orders.
     *
     * Authorises each order individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            Order::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Order $order) => $this->authorize('restore', $order)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('orders.index')
            ->with(
                'success',
                count($result['restored']).' orders restored.'
            );
    }

    /**
     * Import orders from an uploaded CSV file.
     *
     * Authorisation is handled by ImportOrderRequest::authorize().
     */
    public function import(ImportOrderRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('orders.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export orders matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            Order::class
        );

        return $this->management->export(
            $request->only([
                'search',
                'trashed',
            ])
        );
    }

    /**
     * Get the list of selectable "owner" options for a given orderable type.
     *
     * Authorises via the 'create' policy, as the options are only needed
     * when building an order. The type is cast to a string so an array
     * query parameter cannot reach the QueryService.
     */
    public function orderableOptions(Request $request): JsonResponse
    {
        $this->authorize(
            'create',
            Order::class
        );

        $options = $this->query->getOrderableOptions(
            $request->string('type')->toString()
        );

        return response()->json($options);
    }

    /**
     * Parse and validate an uploaded CSV, returning a per-row preview
     * without persisting anything.
     *
     * Authorisation is handled by ImportOrderRequest::authorize().
     */
    public function importPreview(ImportOrderRequest $request): JsonResponse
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
            Order::class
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
