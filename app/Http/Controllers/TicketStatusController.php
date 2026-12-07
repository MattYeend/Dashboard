<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\TicketStatuses\ImportTicketStatusRequest;
use App\Http\Requests\TicketStatuses\StoreTicketStatusRequest;
use App\Http\Requests\TicketStatuses\UpdateTicketStatusRequest;
use App\Models\TicketStatus;
use App\Services\TicketStatuses\ManagementService;
use App\Services\TicketStatuses\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketStatusController extends Controller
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
            TicketStatus::class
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
            'TicketStatuses/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new ticket status.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            TicketStatus::class
        );

        return Inertia::render('TicketStatuses/Create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreTicketStatusRequest.
     */
    public function store(StoreTicketStatusRequest $request): JsonResponse|RedirectResponse
    {
        $ticketStatus = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($ticketStatus, 201);
        }

        return redirect()
            ->route(
                'ticket-statuses.show',
                $ticketStatus->id
            )
            ->with(
                'success',
                'Ticket status created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        TicketStatus $ticketStatus,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $ticketStatus
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $ticketStatus
            ),
            ['canEdit' => $request->user()->can('update', $ticketStatus)],
        );

        return Inertia::render(
            'TicketStatuses/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing ticket status.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        TicketStatus $ticketStatus,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $ticketStatus
        );

        $data = $this->query->getById(
            $request->user(),
            $ticketStatus
        );

        return Inertia::render(
            'TicketStatuses/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateTicketStatusRequest.
     */
    public function update(
        UpdateTicketStatusRequest $request,
        TicketStatus $ticketStatus
    ): JsonResponse|RedirectResponse {
        $ticketStatus = $this->management->update(
            $request,
            $ticketStatus
        );

        if ($request->wantsJson()) {
            return response()->json($ticketStatus);
        }

        return redirect()
            ->route(
                'ticket-statuses.show',
                $ticketStatus->id
            )
            ->with(
                'success',
                'Ticket status updated.'
            );
    }

    /**
     * Soft delete a ticket status.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        TicketStatus $ticketStatus
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $ticketStatus
        );

        $this->management->destroy(
            $ticketStatus,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('ticket-statuses.index')
            ->with(
                'success',
                'Ticket status deleted.'
            );
    }

    /**
     * Restore a soft-deleted ticket status.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $ticketStatus = TicketStatus::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $ticketStatus
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('ticket-statuses.index')
            ->with(
                'success',
                'Ticket status restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted ticket status.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $ticketStatus = TicketStatus::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $ticketStatus
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('ticket-statuses.index')
            ->with(
                'success',
                'Ticket status permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple ticket statuses.
     *
     * Authorises each ticket status individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            TicketStatus::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (TicketStatus $ticketStatus) => $this->authorize('delete', $ticketStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('ticket-statuses.index')
            ->with(
                'success',
                count($result['deleted']).' ticket statuses deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted ticket statuses.
     *
     * Authorises each ticket status individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            TicketStatus::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (TicketStatus $ticketStatus) => $this->authorize('restore', $ticketStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('ticket-statuses.index')
            ->with(
                'success',
                count($result['restored']).' ticket statuses restored.'
            );
    }

    /**
     * Import ticket statuses from an uploaded CSV file.
     *
     * Authorisation is handled by ImportTicketStatusRequest::authorize().
     */
    public function import(ImportTicketStatusRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('ticket-statuses.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export ticket statuses matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            TicketStatus::class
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
     * Authorisation is handled by ImportTicketStatusRequest::authorize().
     */
    public function importPreview(ImportTicketStatusRequest $request): JsonResponse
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
            TicketStatus::class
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
