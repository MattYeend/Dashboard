<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\QuoteStatuses\ImportQuoteStatusRequest;
use App\Http\Requests\QuoteStatuses\StoreQuoteStatusRequest;
use App\Http\Requests\QuoteStatuses\UpdateQuoteStatusRequest;
use App\Models\QuoteStatus;
use App\Services\QuoteStatuses\ManagementService;
use App\Services\QuoteStatuses\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuoteStatusController extends Controller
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
            QuoteStatus::class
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
            'QuoteStatuses/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new quote status.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            QuoteStatus::class
        );

        return Inertia::render('QuoteStatuses/Create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreQuoteStatusRequest.
     */
    public function store(StoreQuoteStatusRequest $request): JsonResponse|RedirectResponse
    {
        $quoteStatus = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($quoteStatus, 201);
        }

        return redirect()
            ->route(
                'quote-statuses.show',
                $quoteStatus->id
            )
            ->with(
                'success',
                'Quote status created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        QuoteStatus $quoteStatus,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $quoteStatus
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $quoteStatus
            ),
            ['canEdit' => $request->user()->can('update', $quoteStatus)],
        );

        return Inertia::render(
            'QuoteStatuses/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing quote status.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        QuoteStatus $quoteStatus,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $quoteStatus
        );

        $data = $this->query->getById(
            $request->user(),
            $quoteStatus
        );

        return Inertia::render(
            'QuoteStatuses/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateQuoteStatusRequest.
     */
    public function update(
        UpdateQuoteStatusRequest $request,
        QuoteStatus $quoteStatus
    ): JsonResponse|RedirectResponse {
        $quoteStatus = $this->management->update(
            $request,
            $quoteStatus
        );

        if ($request->wantsJson()) {
            return response()->json($quoteStatus);
        }

        return redirect()
            ->route(
                'quote-statuses.show',
                $quoteStatus->id
            )
            ->with(
                'success',
                'Quote status updated.'
            );
    }

    /**
     * Soft delete a quote status.
     *
     * Authorises via the 'delete' policy before proceeding.
     *
     * System statuses are refused by the policy and again by the deleter service.
     */
    public function destroy(
        Request $request,
        QuoteStatus $quoteStatus
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $quoteStatus
        );

        $this->management->destroy(
            $quoteStatus,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('quote-statuses.index')
            ->with(
                'success',
                'Quote status deleted.'
            );
    }

    /**
     * Restore a soft-deleted quote status.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $quoteStatus = QuoteStatus::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $quoteStatus
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('quote-statuses.index')
            ->with(
                'success',
                'Quote status restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted quote status.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $quoteStatus = QuoteStatus::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $quoteStatus
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('quote-statuses.index')
            ->with(
                'success',
                'Quote status permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple quote statuses.
     *
     * Authorises each quote status individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            QuoteStatus::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (QuoteStatus $quoteStatus) => $this->authorize('delete', $quoteStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('quote-statuses.index')
            ->with(
                'success',
                count($result['deleted']).' quote statuses deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted quote statuses.
     *
     * Authorises each quote status individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            QuoteStatus::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (QuoteStatus $quoteStatus) => $this->authorize('restore', $quoteStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('quote-statuses.index')
            ->with(
                'success',
                count($result['restored']).' quote statuses restored.'
            );
    }

    /**
     * Import quote statuses from an uploaded CSV file.
     *
     * Authorisation is handled by ImportQuoteStatusRequest::authorize().
     */
    public function import(ImportQuoteStatusRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('quote-statuses.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export quote statuses matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            QuoteStatus::class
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
     * Authorisation is handled by ImportQuoteStatusRequest::authorize().
     */
    public function importPreview(ImportQuoteStatusRequest $request): JsonResponse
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
            QuoteStatus::class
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
