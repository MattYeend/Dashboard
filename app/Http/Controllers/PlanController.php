<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Plans\StorePlanRequest;
use App\Http\Requests\Plans\UpdatePlanRequest;
use App\Models\Plan;
use App\Services\Plans\ManagementService;
use App\Services\Plans\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PlanController extends Controller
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
            Plan::class
        );

        $data = $this->query->getPaginated(
            $request->user(),
            $request->only([
                'search',
                'is_active',
                'trashed',
                'sort_by',
                'sort_direction',
                'per_page',
            ])
        );

        return Inertia::render(
            'Plans/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new plan.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            Plan::class
        );

        return Inertia::render(
            'Plans/Create',
            $this->query->getFormData()
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StorePlanRequest.
     */
    public function store(StorePlanRequest $request): JsonResponse|RedirectResponse
    {
        $plan = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($plan, 201);
        }

        return redirect()
            ->route(
                'plans.show',
                $plan->id
            )
            ->with(
                'success',
                'Plan created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        Plan $plan,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $plan
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $plan
            ),
            ['canEdit' => $request->user()->can('update', $plan)],
        );

        return Inertia::render(
            'Plans/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing plan.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        Plan $plan,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $plan
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $plan
            ),
            $this->query->getFormData(),
        );

        return Inertia::render(
            'Plans/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdatePlanRequest.
     */
    public function update(
        UpdatePlanRequest $request,
        Plan $plan
    ): JsonResponse|RedirectResponse {
        $plan = $this->management->update(
            $request,
            $plan
        );

        if ($request->wantsJson()) {
            return response()->json($plan);
        }

        return redirect()
            ->route(
                'plans.show',
                $plan->id
            )
            ->with(
                'success',
                'Plan updated.'
            );
    }

    /**
     * Soft delete a plan.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        Plan $plan
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $plan
        );

        $this->management->destroy(
            $plan,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('plans.index')
            ->with(
                'success',
                'Plan deleted.'
            );
    }

    /**
     * Restore a soft-deleted plan.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $plan = Plan::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $plan
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('plans.index')
            ->with(
                'success',
                'Plan restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted plan.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $plan = Plan::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $plan
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('plans.index')
            ->with(
                'success',
                'Plan permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple plans.
     *
     * Authorises each plan individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            Plan::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Plan $plan) => $this->authorize('delete', $plan)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('plans.index')
            ->with(
                'success',
                count($result['deleted']).' plans deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted plans.
     *
     * Authorises each plan individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            Plan::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Plan $plan) => $this->authorize('restore', $plan)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('plans.index')
            ->with(
                'success',
                count($result['restored']).' plans restored.'
            );
    }
}
