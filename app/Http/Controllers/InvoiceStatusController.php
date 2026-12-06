<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\InvoiceStatuses\ImportInvoiceStatusRequest;
use App\Http\Requests\InvoiceStatuses\StoreInvoiceStatusRequest;
use App\Http\Requests\InvoiceStatuses\UpdateInvoiceStatusRequest;
use App\Models\InvoiceStatus;
use App\Services\InvoiceStatuses\ManagementService;
use App\Services\InvoiceStatuses\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceStatusController extends Controller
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
            InvoiceStatus::class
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
            'InvoiceStatuses/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new invoice status.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            InvoiceStatus::class
        );

        return Inertia::render('InvoiceStatuses/Create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreInvoiceStatusRequest.
     */
    public function store(StoreInvoiceStatusRequest $request): JsonResponse|RedirectResponse
    {
        $invoiceStatus = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($invoiceStatus, 201);
        }

        return redirect()
            ->route(
                'invoice-statuses.show',
                $invoiceStatus->id
            )
            ->with(
                'success',
                'Invoice status created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        InvoiceStatus $invoiceStatus,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $invoiceStatus
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $invoiceStatus
            ),
            ['canEdit' => $request->user()->can('update', $invoiceStatus)],
        );

        return Inertia::render(
            'InvoiceStatuses/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing invoice status.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        InvoiceStatus $invoiceStatus,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $invoiceStatus
        );

        $data = $this->query->getById(
            $request->user(),
            $invoiceStatus
        );

        return Inertia::render(
            'InvoiceStatuses/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateInvoiceStatusRequest.
     */
    public function update(
        UpdateInvoiceStatusRequest $request,
        InvoiceStatus $invoiceStatus
    ): JsonResponse|RedirectResponse {
        $invoiceStatus = $this->management->update(
            $request,
            $invoiceStatus
        );

        if ($request->wantsJson()) {
            return response()->json($invoiceStatus);
        }

        return redirect()
            ->route(
                'invoice-statuses.show',
                $invoiceStatus->id
            )
            ->with(
                'success',
                'Invoice status updated.'
            );
    }

    /**
     * Soft delete an invoice status.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        InvoiceStatus $invoiceStatus
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $invoiceStatus
        );

        $this->management->destroy(
            $invoiceStatus,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('invoice-statuses.index')
            ->with(
                'success',
                'Invoice status deleted.'
            );
    }

    /**
     * Restore a soft-deleted invoice status.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $invoiceStatus = InvoiceStatus::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $invoiceStatus
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('invoice-statuses.index')
            ->with(
                'success',
                'Invoice status restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted invoice status.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $invoiceStatus = InvoiceStatus::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $invoiceStatus
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('invoice-statuses.index')
            ->with(
                'success',
                'Invoice status permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple invoice statuses.
     *
     * Authorises each invoice status individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            InvoiceStatus::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (InvoiceStatus $invoiceStatus) => $this->authorize('delete', $invoiceStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('invoice-statuses.index')
            ->with(
                'success',
                count($result['deleted']).' invoice statuses deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted invoice statuses.
     *
     * Authorises each invoice status individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            InvoiceStatus::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (InvoiceStatus $invoiceStatus) => $this->authorize('restore', $invoiceStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('invoice-statuses.index')
            ->with(
                'success',
                count($result['restored']).' invoice statuses restored.'
            );
    }

    /**
     * Import invoice statuses from an uploaded CSV file.
     *
     * Authorisation is handled by ImportInvoiceStatusRequest::authorize().
     */
    public function import(ImportInvoiceStatusRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('invoice-statuses.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export invoice statuses matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            InvoiceStatus::class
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
     * Authorisation is handled by ImportInvoiceStatusRequest::authorize().
     */
    public function importPreview(ImportInvoiceStatusRequest $request): JsonResponse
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
            InvoiceStatus::class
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
