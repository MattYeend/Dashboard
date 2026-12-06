<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Invoice\GenerateInvoicePdf;
use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Invoices\ImportInvoiceRequest;
use App\Http\Requests\Invoices\StoreInvoiceRequest;
use App\Http\Requests\Invoices\UpdateInvoiceRequest;
use App\Models\Invoice;
use App\Services\Invoices\ManagementService;
use App\Services\Invoices\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceController extends Controller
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
            Invoice::class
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
            'Invoices/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new invoice.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            Invoice::class
        );

        return Inertia::render(
            'Invoices/Create',
            $this->query->getFormData()
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreInvoiceRequest.
     */
    public function store(StoreInvoiceRequest $request): JsonResponse|RedirectResponse
    {
        $invoice = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($invoice, 201);
        }

        return redirect()
            ->route(
                'invoices.show',
                $invoice->id
            )
            ->with(
                'success',
                'Invoice created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        Invoice $invoice,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $invoice
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $invoice
            ),
            ['canEdit' => $request->user()->can('update', $invoice)],
        );

        return Inertia::render(
            'Invoices/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing invoice.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        Invoice $invoice,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $invoice
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $invoice
            ),
            $this->query->getFormData(),
        );

        return Inertia::render(
            'Invoices/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateInvoiceRequest.
     */
    public function update(
        UpdateInvoiceRequest $request,
        Invoice $invoice
    ): JsonResponse|RedirectResponse {
        $invoice = $this->management->update(
            $request,
            $invoice
        );

        if ($request->wantsJson()) {
            return response()->json($invoice);
        }

        return redirect()
            ->route(
                'invoices.show',
                $invoice->id
            )
            ->with(
                'success',
                'Invoice updated.'
            );
    }

    /**
     * Soft delete an invoice.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        Invoice $invoice
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $invoice
        );

        $this->management->destroy(
            $invoice,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('invoices.index')
            ->with(
                'success',
                'Invoice deleted.'
            );
    }

    /**
     * Restore a soft-deleted invoice.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $invoice = Invoice::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $invoice
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('invoices.index')
            ->with(
                'success',
                'Invoice restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted invoice.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $invoice = Invoice::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $invoice
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('invoices.index')
            ->with(
                'success',
                'Invoice permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple invoices.
     *
     * Authorises each invoice individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            Invoice::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Invoice $invoice) => $this->authorize('delete', $invoice)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('invoices.index')
            ->with(
                'success',
                count($result['deleted']).' invoices deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted invoices.
     *
     * Authorises each invoice individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            Invoice::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Invoice $invoice) => $this->authorize('restore', $invoice)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('invoices.index')
            ->with(
                'success',
                count($result['restored']).' invoices restored.'
            );
    }

    /**
     * Mark the specified invoice as sent.
     *
     * Sets status_id to 'Sent', records sent_at, and emails the invoice
     * PDF to the customer.
     *
     * Authorises via the 'send' policy before proceeding.
     */
    public function send(
        Invoice $invoice,
        Request $request
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'send',
            $invoice
        );

        $invoice = $this->management->send(
            $invoice,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json($invoice);
        }

        return redirect()
            ->route(
                'invoices.show',
                $invoice->id
            )
            ->with(
                'success',
                'Invoice sent.'
            );
    }

    /**
     * Mark the specified invoice as paid.
     *
     * Sets status_id to 'Paid' and records paid_at.
     *
     * Authorises via the 'markAsPaid' policy before proceeding.
     */
    public function markAsPaid(
        Invoice $invoice,
        Request $request
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'markAsPaid',
            $invoice
        );

        $invoice = $this->management->markAsPaid(
            $invoice,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json($invoice);
        }

        return redirect()
            ->route(
                'invoices.show',
                $invoice->id
            )
            ->with(
                'success',
                'Invoice marked as paid.'
            );
    }

    /**
     * Mark the specified invoice as unpaid.
     *
     * Reverts status_id to 'Pending' and clears paid_at.
     *
     * Authorises via the 'markAsUnpaid' policy before proceeding.
     */
    public function markAsUnpaid(
        Invoice $invoice,
        Request $request
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'markAsUnpaid',
            $invoice
        );

        $invoice = $this->management->markAsUnpaid(
            $invoice,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json($invoice);
        }

        return redirect()
            ->route(
                'invoices.show',
                $invoice->id
            )
            ->with(
                'success',
                'Invoice marked as unpaid.'
            );
    }

    /**
     * Download the invoice as a PDF.
     *
     * Authorises via the 'view' policy before proceeding.
     */
    public function downloadPdf(
        Invoice $invoice,
        GenerateInvoicePdf $generateInvoicePdf
    ): HttpResponse {
        $this->authorize(
            'view',
            $invoice
        );

        return $generateInvoicePdf->execute($invoice)
            ->download('invoice-'.($invoice->invoice_number ?? $invoice->id).'.pdf');
    }

    /**
     * Import invoices from an uploaded CSV file.
     *
     * Authorisation is handled by ImportInvoiceRequest::authorize().
     */
    public function import(ImportInvoiceRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('invoices.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export invoices matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            Invoice::class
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
     * Authorisation is handled by ImportInvoiceRequest::authorize().
     */
    public function importPreview(ImportInvoiceRequest $request): JsonResponse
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
            Invoice::class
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
