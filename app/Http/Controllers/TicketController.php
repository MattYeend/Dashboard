<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Posts\LinkPostToTicket;
use App\Actions\Posts\SuggestArticlesForTicket;
use App\Actions\Posts\UnlinkPostFromTicket;
use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Tickets\ImportTicketRequest;
use App\Http\Requests\Tickets\LinkArticleRequest;
use App\Http\Requests\Tickets\StoreTicketRequest;
use App\Http\Requests\Tickets\SuggestArticlesRequest;
use App\Http\Requests\Tickets\UpdateTicketRequest;
use App\Models\Organisation;
use App\Models\Post;
use App\Models\Ticket;
use App\Services\Tickets\ManagementService;
use App\Services\Tickets\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketController extends Controller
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
            Ticket::class
        );

        $data = $this->query->getPaginated(
            $request->user(),
            $request->only([
                'search',
                'sort_by',
                'sort_direction',
                'trashed',
                'per_page',
                'ticket_status_id',
                'ticket_priority_id',
                'assigned_to',
                'due_date_from',
                'due_date_to',
                'label_id',
            ])
        );

        return Inertia::render(
            'Tickets/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new ticket.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            Ticket::class
        );

        return Inertia::render(
            'Tickets/Create',
            $this->query->getFormData()
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreTicketRequest.
     */
    public function store(StoreTicketRequest $request): JsonResponse|RedirectResponse
    {
        $ticket = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($ticket, 201);
        }

        return redirect()
            ->route(
                'tickets.show',
                $ticket->id
            )
            ->with(
                'success',
                'Ticket created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        Ticket $ticket,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $ticket
        );

        $data = $this->query->getById(
            $request->user(),
            $ticket
        );

        $data['ticket']['articles'] = $ticket->knowledgeBaseArticles()
            ->get([
                'posts.id',
                'posts.title',
                'posts.visibility',
                'posts.slug',
            ])
            ->makeHidden('pivot');

        $data['can_link_articles'] = $request->user()->can(
            'linkArticle',
            $ticket
        );

        $data['organisation_slug'] = Organisation::current()?->slug;

        return Inertia::render(
            'Tickets/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing ticket.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        Ticket $ticket,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $ticket
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $ticket
            ),
            $this->query->getFormData(),
        );

        return Inertia::render(
            'Tickets/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateTicketRequest.
     */
    public function update(
        UpdateTicketRequest $request,
        Ticket $ticket
    ): JsonResponse|RedirectResponse {
        $ticket = $this->management->update(
            $request,
            $ticket
        );

        if ($request->wantsJson()) {
            return response()->json($ticket);
        }

        return redirect()
            ->route(
                'tickets.show',
                $ticket->id
            )
            ->with(
                'success',
                'Ticket updated.'
            );
    }

    /**
     * Soft delete a ticket.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        Ticket $ticket
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $ticket
        );

        $this->management->destroy(
            $ticket,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('tickets.index')
            ->with(
                'success',
                'Ticket deleted.'
            );
    }

    /**
     * Restore a soft-deleted ticket.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $ticket = Ticket::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $ticket
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('tickets.index')
            ->with(
                'success',
                'Ticket restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted ticket.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $ticket = Ticket::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $ticket
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('tickets.index')
            ->with(
                'success',
                'Ticket permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple tickets.
     *
     * Authorises each ticket individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            Ticket::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Ticket $ticket) => $this->authorize('delete', $ticket)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('tickets.index')
            ->with(
                'success',
                count($result['deleted']).' tickets deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted tickets.
     *
     * Authorises each ticket individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            Ticket::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Ticket $ticket) => $this->authorize('restore', $ticket)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('tickets.index')
            ->with(
                'success',
                count($result['restored']).' tickets restored.'
            );
    }

    /**
     * Mark the specified ticket as resolved.
     *
     * Authorises via the 'update' policy before proceeding.
     */
    public function resolve(
        Request $request,
        Ticket $ticket
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'update',
            $ticket
        );

        $ticket = $this->management->resolve(
            $ticket,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json($ticket);
        }

        return redirect()
            ->route(
                'tickets.show',
                $ticket->id
            )
            ->with(
                'success',
                'Ticket resolved.'
            );
    }

    /**
     * Mark the specified ticket as unresolved.
     *
     * Authorises via the 'update' policy before proceeding.
     */
    public function unresolve(
        Request $request,
        Ticket $ticket
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'update',
            $ticket
        );

        $ticket = $this->management->unresolve(
            $ticket,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json($ticket);
        }

        return redirect()
            ->route(
                'tickets.show',
                $ticket->id
            )
            ->with(
                'success',
                'Ticket reopened.'
            );
    }

    /**
     * Import tickets from an uploaded CSV file.
     *
     * Authorisation is handled by ImportTicketRequest::authorize().
     */
    public function import(ImportTicketRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('tickets.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export tickets matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            Ticket::class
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
     * Authorisation is handled by ImportTicketRequest::authorize().
     */
    public function importPreview(ImportTicketRequest $request): JsonResponse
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
            Ticket::class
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

    /**
     * Link a knowledge base article to a ticket.
     *
     * Validation and authorisation are handled upstream by
     * LinkArticleRequest.
     */
    public function linkArticle(
        LinkArticleRequest $request,
        Ticket $ticket,
        LinkPostToTicket $action
    ): RedirectResponse {
        $post = Post::query()->findOrFail(
            $request->integer('post_id')
        );

        $action(
            $post,
            $ticket,
            $request->user()
        );

        return back()
            ->with(
                'success',
                'Article linked to ticket.'
            );
    }

    /**
     * Remove a knowledge base article from a ticket.
     *
     * Authorises via the 'linkArticle' policy before proceeding.
     */
    public function unlinkArticle(
        Request $request,
        Ticket $ticket,
        Post $post,
        UnlinkPostFromTicket $action
    ): RedirectResponse {
        $this->authorize(
            'linkArticle',
            $ticket
        );

        $action(
            $post,
            $ticket,
            $request->user()
        );

        return back()
            ->with(
                'success',
                'Article removed from ticket.'
            );
    }

    /**
     * Suggest knowledge base articles for a ticket.
     *
     * Authorisation is handled by SuggestArticlesRequest::authorize().
     */
    public function suggestArticles(
        SuggestArticlesRequest $request,
        Ticket $ticket,
        SuggestArticlesForTicket $suggest,
    ): JsonResponse {
        return response()->json([
            'data' => $suggest(
                $ticket,
                $request->validated('q')
            ),
        ]);
    }
}
