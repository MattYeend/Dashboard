<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Notifications\QueryService;
use App\Services\Notifications\UpdaterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    /**
     * Inject the required services into the controller.
     */
    public function __construct(
        protected readonly QueryService $query,
        protected readonly UpdaterService $updater,
    ) {}

    /**
     * Display a paginated list of the authenticated user's notifications.
     *
     * Notifications are always scoped to the authenticated user by the
     * QueryService, so no policy check is required.
     */
    public function index(Request $request): Response
    {
        return Inertia::render(
            'Notifications/Index',
            [
                'notifications' => $this->query->paginated($request->user()),
            ]
        );
    }

    /**
     * Display the authenticated user's unread notifications.
     */
    public function unread(Request $request): Response
    {
        return Inertia::render(
            'Notifications/Unread',
            [
                'notifications' => $this->query->unread($request->user()),
            ]
        );
    }

    /**
     * Mark a single notification as read.
     *
     * The UpdaterService only touches notifications belonging to the
     * authenticated user.
     */
    public function markAsRead(
        Request $request,
        string $id
    ): RedirectResponse {
        $this->updater->markAsRead(
            $request->user(),
            $id
        );

        return back();
    }

    /**
     * Mark all of the authenticated user's notifications as read.
     */
    public function markAllAsRead(Request $request): RedirectResponse
    {
        $this->updater->markAllAsRead($request->user());

        return back()
            ->with(
                'success',
                'All notifications marked as read.'
            );
    }
}
