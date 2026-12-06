<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Activities\StoreActivityRequest;
use App\Http\Requests\Activities\UpdateActivityRequest;
use App\Http\Requests\BulkIdsRequest;
use App\Models\Activity;
use App\Services\Activities\ManagementService;
use App\Services\Activities\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActivityController extends Controller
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
     * Returns a single record's paginated timeline as JSON. There is no
     * dedicated Activities/Index Inertia page: this is called from
     * ActivityTimeline.vue, embedded on the Company, Contact, Deal and
     * Order Show pages, via axios.
     *
     * Authorises via the 'viewAny' policy before returning data.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize(
            'viewAny',
            Activity::class
        );

        $data = $this->query->getPaginated(
            $request->user(),
            $request->only([
                'activityable_type',
                'activityable_id',
                'type',
                'search',
                'date_from',
                'date_to',
                'sort_by',
                'sort_direction',
                'trashed',
                'per_page',
            ])
        );

        return response()
            ->json($data);
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreActivityRequest.
     */
    public function store(StoreActivityRequest $request): JsonResponse|RedirectResponse
    {
        $activity = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($activity, 201);
        }

        return back()
            ->with(
                'success',
                'Activity logged.'
            );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation is handled upstream by UpdateActivityRequest. The
     * 'update' policy is also checked here, as the request can be reached
     * for activities the user is not allowed to modify.
     */
    public function update(
        UpdateActivityRequest $request,
        Activity $activity
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'update',
            $activity
        );

        $activity = $this->management->update(
            $request,
            $activity
        );

        if ($request->wantsJson()) {
            return response()->json($activity);
        }

        return back()
            ->with(
                'success',
                'Activity updated.'
            );
    }

    /**
     * Soft delete an activity.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        Activity $activity
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $activity
        );

        $this->management->destroy(
            $activity,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return back()
            ->with(
                'success',
                'Activity deleted.'
            );
    }

    /**
     * Restore a soft-deleted activity.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $activity = Activity::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $activity
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return back()
            ->with(
                'success',
                'Activity restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted activity.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $activity = Activity::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $activity
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return back()
            ->with(
                'success',
                'Activity permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple activities.
     *
     * Authorises each activity individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            Activity::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Activity $activity) => $this->authorize('delete', $activity)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return back()
            ->with(
                'success',
                count($result['deleted']).' activities deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted activities.
     *
     * Authorises each activity individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            Activity::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Activity $activity) => $this->authorize('restore', $activity)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return back()
            ->with(
                'success',
                count($result['restored']).' activities restored.'
            );
    }

    /**
     * Export activities matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            Activity::class
        );

        return $this->management->export(
            $request->only([
                'activityable_type',
                'activityable_id',
                'type',
                'date_from',
                'date_to',
                'trashed',
            ])
        );
    }
}
