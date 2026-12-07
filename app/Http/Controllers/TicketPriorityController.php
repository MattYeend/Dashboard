<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\TicketPriorities\ImportTicketPriorityRequest;
use App\Http\Requests\TicketPriorities\StoreTicketPriorityRequest;
use App\Http\Requests\TicketPriorities\UpdateTicketPriorityRequest;
use App\Models\TicketPriority;
use App\Services\TicketPriorities\ManagementService;
use App\Services\TicketPriorities\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketPriorityController extends Controller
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
            TicketPriority::class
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
            'TicketPriorities/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new ticket priority.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            TicketPriority::class
        );

        return Inertia::render('TicketPriorities/Create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreTicketPriorityRequest.
     */
    public function store(StoreTicketPriorityRequest $request): JsonResponse|RedirectResponse
    {
        $ticketPriority = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($ticketPriority, 201);
        }

        return redirect()
            ->route(
                'ticket-priorities.show',
                $ticketPriority->id
            )
            ->with(
                'success',
                'Ticket priority created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        TicketPriority $ticketPriority,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $ticketPriority
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $ticketPriority
            ),
            ['canEdit' => $request->user()->can('update', $ticketPriority)],
        );

        return Inertia::render(
            'TicketPriorities/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing ticket priority.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        TicketPriority $ticketPriority,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $ticketPriority
        );

        $data = $this->query->getById(
            $request->user(),
            $ticketPriority
        );

        return Inertia::render(
            'TicketPriorities/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateTicketPriorityRequest.
     */
    public function update(
        UpdateTicketPriorityRequest $request,
        TicketPriority $ticketPriority
    ): JsonResponse|RedirectResponse {
        $ticketPriority = $this->management->update(
            $request,
            $ticketPriority
        );

        if ($request->wantsJson()) {
            return response()->json($ticketPriority);
        }

        return redirect()
            ->route(
                'ticket-priorities.show',
                $ticketPriority->id
            )
            ->with(
                'success',
                'Ticket priority updated.'
            );
    }

    /**
     * Soft delete a ticket priority.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        TicketPriority $ticketPriority
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $ticketPriority
        );

        $this->management->destroy(
            $ticketPriority,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('ticket-priorities.index')
            ->with(
                'success',
                'Ticket priority deleted.'
            );
    }

    /**
     * Restore a soft-deleted ticket priority.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $ticketPriority = TicketPriority::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $ticketPriority
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('ticket-priorities.index')
            ->with(
                'success',
                'Ticket priority restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted ticket priority.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $ticketPriority = TicketPriority::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $ticketPriority
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('ticket-priorities.index')
            ->with(
                'success',
                'Ticket priority permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple ticket priorities.
     *
     * Authorises each ticket priority individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            TicketPriority::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (TicketPriority $ticketPriority) => $this->authorize('delete', $ticketPriority)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('ticket-priorities.index')
            ->with(
                'success',
                count($result['deleted']).' ticket priorities deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted ticket priorities.
     *
     * Authorises each ticket priority individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            TicketPriority::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (TicketPriority $ticketPriority) => $this->authorize('restore', $ticketPriority)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('ticket-priorities.index')
            ->with(
                'success',
                count($result['restored']).' ticket priorities restored.'
            );
    }

    /**
     * Import ticket priorities from an uploaded CSV file.
     *
     * Authorisation is handled by ImportTicketPriorityRequest::authorize().
     */
    public function import(ImportTicketPriorityRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('ticket-priorities.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export ticket priorities matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            TicketPriority::class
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
     * Authorisation is handled by ImportTicketPriorityRequest::authorize().
     */
    public function importPreview(ImportTicketPriorityRequest $request): JsonResponse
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
            TicketPriority::class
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
