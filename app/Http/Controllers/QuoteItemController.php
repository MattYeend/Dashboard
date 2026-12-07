<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\QuoteItems\ImportQuoteItemRequest;
use App\Http\Requests\QuoteItems\StoreQuoteItemRequest;
use App\Http\Requests\QuoteItems\UpdateQuoteItemRequest;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Services\QuoteItems\ManagementService;
use App\Services\QuoteItems\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuoteItemController extends Controller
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
     * Display a listing of the quote's items.
     *
     * Authorises via the 'viewAny' policy before returning data.
     */
    public function index(
        Quote $quote,
        Request $request
    ): Response {
        $this->authorize(
            'viewAny',
            QuoteItem::class
        );

        $data = $this->query->getPaginated(
            $request->user(),
            $quote,
            $request->only([
                'search',
                'sort_by',
                'sort_direction',
                'trashed',
                'per_page',
            ])
        );

        return Inertia::render(
            'QuoteItems/Index',
            $data
        );
    }

    /**
     * Show the form for adding an item to the quote.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(Quote $quote): Response
    {
        $this->authorize(
            'create',
            QuoteItem::class
        );

        return Inertia::render(
            'QuoteItems/Create',
            $this->query->getFormData($quote)
        );
    }

    /**
     * Store a newly created quote item.
     *
     * Validation and authorisation are handled upstream by
     * StoreQuoteItemRequest.
     */
    public function store(
        StoreQuoteItemRequest $request,
        Quote $quote
    ): JsonResponse|RedirectResponse {
        $item = $this->management->store(
            $request,
            $quote
        );

        if ($request->wantsJson()) {
            return response()->json($item, 201);
        }

        return redirect()
            ->route(
                'quotes.items.show',
                [$quote->id, $item->id]
            )
            ->with(
                'success',
                'Quote item created.'
            );
    }

    /**
     * Display the specified quote item.
     *
     * Authorises via the 'view' policy before rendering. The item must
     * belong to the quote in the URL.
     */
    public function show(
        Quote $quote,
        QuoteItem $quoteItem,
        Request $request
    ): Response {
        $this->assertBelongsToQuote(
            $quote,
            $quoteItem
        );

        $this->authorize(
            'view',
            $quoteItem
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $quote,
                $quoteItem
            ),
            ['canEdit' => $request->user()->can('update', $quoteItem)],
        );

        return Inertia::render(
            'QuoteItems/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing quote item.
     *
     * Authorises via the 'update' policy before rendering. The item must
     * belong to the quote in the URL.
     */
    public function edit(
        Quote $quote,
        QuoteItem $quoteItem,
        Request $request
    ): Response {
        $this->assertBelongsToQuote(
            $quote,
            $quoteItem
        );

        $this->authorize(
            'update',
            $quoteItem
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $quote,
                $quoteItem
            ),
            $this->query->getFormData($quote),
        );

        return Inertia::render(
            'QuoteItems/Edit',
            $data
        );
    }

    /**
     * Update the specified quote item.
     *
     * Validation and authorisation are handled upstream by
     * UpdateQuoteItemRequest. The item must belong to the quote in the URL.
     */
    public function update(
        UpdateQuoteItemRequest $request,
        Quote $quote,
        QuoteItem $quoteItem
    ): JsonResponse|RedirectResponse {
        $this->assertBelongsToQuote(
            $quote,
            $quoteItem
        );

        $item = $this->management->update(
            $request,
            $quoteItem
        );

        if ($request->wantsJson()) {
            return response()->json($item);
        }

        return redirect()
            ->route(
                'quotes.items.show',
                [$quote->id, $item->id]
            )
            ->with(
                'success',
                'Quote item updated.'
            );
    }

    /**
     * Soft delete a quote item.
     *
     * Authorises via the 'delete' policy before proceeding. The item must
     * belong to the quote in the URL.
     */
    public function destroy(
        Request $request,
        Quote $quote,
        QuoteItem $quoteItem
    ): JsonResponse|RedirectResponse {
        $this->assertBelongsToQuote(
            $quote,
            $quoteItem
        );

        $this->authorize(
            'delete',
            $quoteItem
        );

        $this->management->destroy(
            $quoteItem,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route(
                'quotes.items.index',
                $quote->id
            )
            ->with(
                'success',
                'Quote item deleted.'
            );
    }

    /**
     * Restore a soft-deleted quote item.
     *
     * Route model binding excludes trashed records, so the item is resolved
     * manually through the parent quote.
     *
     * Authorises via the 'restore' policy before proceeding.
     */
    public function restore(
        Quote $quote,
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $item = $quote->items()->onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $item
        );

        $this->management->restore(
            $quote,
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route(
                'quotes.items.index',
                $quote->id
            )
            ->with(
                'success',
                'Quote item restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted quote item.
     *
     * Only records that are already soft-deleted can be force deleted.
     *
     * Authorises via the 'forceDelete' policy before proceeding.
     */
    public function forceDelete(
        Quote $quote,
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $item = $quote->items()->onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $item
        );

        $this->management->forceDelete(
            $quote,
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route(
                'quotes.items.index',
                $quote->id
            )
            ->with(
                'success',
                'Quote item permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple quote items.
     *
     * Authorises each item individually via the 'delete' policy.
     */
    public function bulkDelete(
        Quote $quote,
        BulkIdsRequest $request
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'bulkDelete',
            QuoteItem::class
        );

        $result = $this->management->bulkDelete(
            $quote,
            $request->validated('ids'),
            $request->user(),
            fn (QuoteItem $item) => $this->authorize('delete', $item)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route(
                'quotes.items.index',
                $quote->id
            )
            ->with(
                'success',
                count($result['deleted']).' quote items deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted quote items.
     *
     * Authorises each item individually via the 'restore' policy.
     */
    public function bulkRestore(
        Quote $quote,
        BulkIdsRequest $request
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'bulkRestore',
            QuoteItem::class
        );

        $result = $this->management->bulkRestore(
            $quote,
            $request->validated('ids'),
            $request->user(),
            fn (QuoteItem $item) => $this->authorize('restore', $item)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route(
                'quotes.items.index',
                $quote->id
            )
            ->with(
                'success',
                count($result['restored']).' quote items restored.'
            );
    }

    /**
     * Import quote items from an uploaded CSV file.
     *
     * Authorisation is handled by ImportQuoteItemRequest::authorize().
     */
    public function import(
        ImportQuoteItemRequest $request,
        Quote $quote
    ): JsonResponse|RedirectResponse {
        $result = $this->management->import(
            $request,
            $quote
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route(
                'quotes.items.index',
                $quote->id
            )
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export the quote's items as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(
        Quote $quote,
        Request $request
    ): JsonResponse|RedirectResponse|StreamedResponse {
        $this->authorize(
            'export',
            [QuoteItem::class, $quote]
        );

        return $this->management->export(
            $request->only([
                'search',
                'trashed',
            ]),
            $quote
        );
    }

    /**
     * Parse and validate an uploaded CSV against the quote, returning a
     * per-row preview without persisting anything.
     *
     * Authorisation is handled by ImportQuoteItemRequest::authorize().
     */
    public function importPreview(
        ImportQuoteItemRequest $request,
        Quote $quote
    ): JsonResponse {
        $importer = $this->management->importer($quote);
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
     * Commit a previously previewed import into the quote.
     *
     * Authorises via the 'import' policy before proceeding.
     */
    public function importCommit(
        Request $request,
        Quote $quote
    ): JsonResponse {
        $this->authorize(
            'import',
            [QuoteItem::class, $quote]
        );

        $request->validate([
            'token' => [
                'required',
                'uuid',
            ],
        ]);

        try {
            $result = $this->management->importer($quote)->commit(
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
     * Abort with a 404 when the item does not belong to the quote in the URL.
     *
     * Guards against reading or changing another quote's item by pairing a
     * permitted quote ID with a foreign item ID.
     */
    private function assertBelongsToQuote(
        Quote $quote,
        QuoteItem $quoteItem
    ): void {
        abort_unless(
            $quoteItem->quote_id === $quote->id,
            404
        );
    }
}
