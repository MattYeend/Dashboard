<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\NotificationBroadcasts\StoreNotificationBroadcastRequest;
use App\Http\Requests\NotificationBroadcasts\UpdateNotificationBroadcastRequest;
use App\Models\NotificationBroadcast;
use App\Services\NotificationBroadcasts\ManagementService;
use App\Services\NotificationBroadcasts\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationBroadcastController extends Controller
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
            NotificationBroadcast::class
        );

        $data = $this->query->getPaginated(
            $request->user(),
            $request->only([
                'search',
                'audience_type',
                'sort_by',
                'sort_direction',
                'trashed',
                'per_page',
            ])
        );

        return Inertia::render(
            'NotificationBroadcasts/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new notification broadcast.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            NotificationBroadcast::class
        );

        return Inertia::render('NotificationBroadcasts/Create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreNotificationBroadcastRequest.
     */
    public function store(StoreNotificationBroadcastRequest $request): JsonResponse|RedirectResponse
    {
        $notificationBroadcast = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($notificationBroadcast, 201);
        }

        return redirect()
            ->route(
                'notification-broadcasts.show',
                $notificationBroadcast->id
            )
            ->with(
                'success',
                'Notification broadcast created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        NotificationBroadcast $notificationBroadcast,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $notificationBroadcast
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $notificationBroadcast
            ),
            ['canEdit' => $request->user()->can('update', $notificationBroadcast)],
        );

        return Inertia::render(
            'NotificationBroadcasts/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing notification broadcast.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        NotificationBroadcast $notificationBroadcast,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $notificationBroadcast
        );

        $data = $this->query->getById(
            $request->user(),
            $notificationBroadcast
        );

        return Inertia::render(
            'NotificationBroadcasts/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateNotificationBroadcastRequest.
     */
    public function update(
        UpdateNotificationBroadcastRequest $request,
        NotificationBroadcast $notificationBroadcast
    ): JsonResponse|RedirectResponse {
        $notificationBroadcast = $this->management->update(
            $request,
            $notificationBroadcast
        );

        if ($request->wantsJson()) {
            return response()->json($notificationBroadcast);
        }

        return redirect()
            ->route(
                'notification-broadcasts.show',
                $notificationBroadcast->id
            )
            ->with(
                'success',
                'Notification broadcast updated.'
            );
    }

    /**
     * Soft delete a notification broadcast.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        NotificationBroadcast $notificationBroadcast
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $notificationBroadcast
        );

        $this->management->destroy(
            $notificationBroadcast,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('notification-broadcasts.index')
            ->with(
                'success',
                'Notification broadcast deleted.'
            );
    }

    /**
     * Restore a soft-deleted notification broadcast.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $notificationBroadcast = NotificationBroadcast::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $notificationBroadcast
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('notification-broadcasts.index')
            ->with(
                'success',
                'Notification broadcast restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted notification broadcast.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $notificationBroadcast = NotificationBroadcast::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $notificationBroadcast
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('notification-broadcasts.index')
            ->with(
                'success',
                'Notification broadcast permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple notification broadcasts.
     *
     * Authorises each notification broadcast individually via the 'delete'
     * policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            NotificationBroadcast::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (NotificationBroadcast $notificationBroadcast) => $this->authorize('delete', $notificationBroadcast)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('notification-broadcasts.index')
            ->with(
                'success',
                count($result['deleted']).' notification broadcasts deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted notification broadcasts.
     *
     * Authorises each notification broadcast individually via the
     * 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            NotificationBroadcast::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (NotificationBroadcast $notificationBroadcast) => $this->authorize('restore', $notificationBroadcast)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('notification-broadcasts.index')
            ->with(
                'success',
                count($result['restored']).' notification broadcasts restored.'
            );
    }

    /**
     * Send a notification broadcast to its configured audience.
     *
     * Authorises via the 'send' policy before proceeding. The policy
     * itself also blocks a broadcast being sent twice.
     */
    public function send(
        Request $request,
        NotificationBroadcast $notificationBroadcast
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'send',
            $notificationBroadcast
        );

        $notificationBroadcast = $this->management->send(
            $notificationBroadcast,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json($notificationBroadcast);
        }

        return redirect()
            ->route(
                'notification-broadcasts.show',
                $notificationBroadcast->id
            )
            ->with(
                'success',
                'Notification broadcast sent.'
            );
    }
}
