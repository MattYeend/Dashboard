<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\InvoiceItems\ImportInvoiceItemRequest;
use App\Http\Requests\InvoiceItems\StoreInvoiceItemRequest;
use App\Http\Requests\InvoiceItems\UpdateInvoiceItemRequest;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Services\InvoiceItems\ManagementService;
use App\Services\InvoiceItems\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceItemController extends Controller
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
     * Display a listing of the invoice's items.
     *
     * Authorises via the 'viewAny' policy before returning data.
     */
    public function index(
        Invoice $invoice,
        Request $request
    ): Response {
        $this->authorize(
            'viewAny',
            InvoiceItem::class
        );

        $data = $this->query->getPaginated(
            $request->user(),
            $invoice,
            $request->only([
                'search',
                'sort_by',
                'sort_direction',
                'trashed',
                'per_page',
            ])
        );

        return Inertia::render(
            'InvoiceItems/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new invoice item.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(Invoice $invoice): Response
    {
        $this->authorize(
            'create',
            InvoiceItem::class
        );

        return Inertia::render(
            'InvoiceItems/Create',
            $this->query->getFormData($invoice)
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreInvoiceItemRequest.
     */
    public function store(
        StoreInvoiceItemRequest $request,
        Invoice $invoice
    ): JsonResponse|RedirectResponse {
        $invoiceItem = $this->management->store(
            $request,
            $invoice
        );

        if ($request->wantsJson()) {
            return response()->json($invoiceItem, 201);
        }

        return redirect()
            ->route(
                'invoices.items.show',
                [$invoice->id, $invoiceItem->id]
            )
            ->with(
                'success',
                'Invoice item created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        Invoice $invoice,
        InvoiceItem $invoiceItem,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $invoiceItem
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $invoice,
                $invoiceItem
            ),
            ['canEdit' => $request->user()->can('update', $invoiceItem)],
        );

        return Inertia::render(
            'InvoiceItems/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing invoice item.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        Invoice $invoice,
        InvoiceItem $invoiceItem,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $invoiceItem
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $invoice,
                $invoiceItem
            ),
            $this->query->getFormData($invoice),
        );

        return Inertia::render(
            'InvoiceItems/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateInvoiceItemRequest.
     */
    public function update(
        UpdateInvoiceItemRequest $request,
        Invoice $invoice,
        InvoiceItem $invoiceItem
    ): JsonResponse|RedirectResponse {
        $invoiceItem = $this->management->update(
            $request,
            $invoiceItem
        );

        if ($request->wantsJson()) {
            return response()->json($invoiceItem);
        }

        return redirect()
            ->route(
                'invoices.items.show',
                [$invoice->id, $invoiceItem->id]
            )
            ->with(
                'success',
                'Invoice item updated.'
            );
    }

    /**
     * Soft delete an invoice item.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        Invoice $invoice,
        InvoiceItem $invoiceItem
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $invoiceItem
        );

        $this->management->destroy(
            $invoiceItem,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('invoices.items.index', $invoice->id)
            ->with(
                'success',
                'Invoice item deleted.'
            );
    }

    /**
     * Restore a soft-deleted invoice item.
     *
     * Resolves the trashed model manually, scoped to its parent invoice,
     * since route model binding excludes soft-deleted records by default.
     */
    public function restore(
        Invoice $invoice,
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $invoiceItem = $invoice->items()->onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $invoiceItem
        );

        $this->management->restore(
            $invoice,
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('invoices.items.index', $invoice->id)
            ->with(
                'success',
                'Invoice item restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted invoice item.
     *
     * Only records that are already soft-deleted, and that belong to the
     * parent invoice, can be force deleted.
     */
    public function forceDelete(
        Invoice $invoice,
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $invoiceItem = $invoice->items()->onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $invoiceItem
        );

        $this->management->forceDelete(
            $invoice,
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('invoices.items.index', $invoice->id)
            ->with(
                'success',
                'Invoice item permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple invoice items of the invoice.
     *
     * Authorises each invoice item individually via the 'delete' policy.
     */
    public function bulkDelete(
        Invoice $invoice,
        BulkIdsRequest $request
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'bulkDelete',
            InvoiceItem::class
        );

        $result = $this->management->bulkDelete(
            $invoice,
            $request->validated('ids'),
            $request->user(),
            fn (InvoiceItem $invoiceItem) => $this->authorize('delete', $invoiceItem)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('invoices.items.index', $invoice->id)
            ->with(
                'success',
                count($result['deleted']).' invoice items deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted invoice items of the invoice.
     *
     * Authorises each invoice item individually via the 'restore' policy.
     */
    public function bulkRestore(
        Invoice $invoice,
        BulkIdsRequest $request
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'bulkRestore',
            InvoiceItem::class
        );

        $result = $this->management->bulkRestore(
            $invoice,
            $request->validated('ids'),
            $request->user(),
            fn (InvoiceItem $invoiceItem) => $this->authorize('restore', $invoiceItem)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('invoices.items.index', $invoice->id)
            ->with(
                'success',
                count($result['restored']).' invoice items restored.'
            );
    }

    /**
     * Import invoice items from an uploaded CSV file, scoped to one invoice.
     *
     * Authorisation is handled by ImportInvoiceItemRequest::authorize().
     */
    public function import(
        ImportInvoiceItemRequest $request,
        Invoice $invoice
    ): JsonResponse|RedirectResponse {
        $result = $this->management->import(
            $request,
            $invoice
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('invoices.items.index', $invoice->id)
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export an invoice's items matching the current filters as a CSV
     * download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(
        Invoice $invoice,
        Request $request
    ): JsonResponse|RedirectResponse|StreamedResponse {
        $this->authorize(
            'export',
            InvoiceItem::class
        );

        return $this->management->export(
            $invoice,
            $request->only([
                'search',
                'trashed',
            ])
        );
    }

    /**
     * Parse and validate an uploaded CSV, returning a per-row preview
     * without persisting anything, scoped to one invoice.
     *
     * Authorisation is handled by ImportInvoiceItemRequest::authorize().
     */
    public function importPreview(
        ImportInvoiceItemRequest $request,
        Invoice $invoice
    ): JsonResponse {
        $importer = $this->management->importer();
        $token = $importer->storeUpload(
            $request->file('file'),
            $request->user()->id,
            ['invoice' => $invoice]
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
    public function importCommit(
        Request $request,
        Invoice $invoice
    ): JsonResponse {
        $this->authorize(
            'import',
            InvoiceItem::class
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
