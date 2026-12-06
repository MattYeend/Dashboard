<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Permissions\AssignPermissionRolesRequest;
use App\Http\Requests\Permissions\StorePermissionRequest;
use App\Http\Requests\Permissions\UpdatePermissionRequest;
use App\Models\Permission;
use App\Services\Permissions\ManagementService;
use App\Services\Permissions\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PermissionController extends Controller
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
            Permission::class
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
            'Permissions/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new permission.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            Permission::class
        );

        return Inertia::render('Permissions/Create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StorePermissionRequest.
     */
    public function store(StorePermissionRequest $request): JsonResponse|RedirectResponse
    {
        $permission = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($permission, 201);
        }

        return redirect()
            ->route(
                'permissions.show',
                $permission->id
            )
            ->with(
                'success',
                'Permission created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        int $id,
        Request $request
    ): Response {
        $permission = Permission::withTrashed()->findOrFail($id);

        $this->authorize(
            'view',
            $permission
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $permission
            ),
            ['canEdit' => $request->user()->can('update', $permission)],
        );

        return Inertia::render(
            'Permissions/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing permission.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        int $id,
        Request $request
    ): Response {
        $permission = Permission::findOrFail($id);

        $this->authorize(
            'update',
            $permission
        );

        $data = $this->query->getById(
            $request->user(),
            $permission
        );

        return Inertia::render(
            'Permissions/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdatePermissionRequest.
     */
    public function update(
        UpdatePermissionRequest $request,
        Permission $permission
    ): JsonResponse|RedirectResponse {
        $permission = $this->management->update(
            $request,
            $permission
        );

        if ($request->wantsJson()) {
            return response()->json($permission);
        }

        return redirect()
            ->route(
                'permissions.show',
                $permission->id
            )
            ->with(
                'success',
                'Permission updated.'
            );
    }

    /**
     * Soft delete a permission.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        Permission $permission
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $permission
        );

        $this->management->destroy(
            $permission,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('permissions.index')
            ->with(
                'success',
                'Permission deleted.'
            );
    }

    /**
     * Restore a soft-deleted permission.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $permission = Permission::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $permission
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('permissions.index')
            ->with(
                'success',
                'Permission restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted permission.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $permission = Permission::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $permission
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('permissions.index')
            ->with(
                'success',
                'Permission permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple permissions.
     *
     * Authorises each permission individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            Permission::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Permission $permission) => $this->authorize('delete', $permission)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('permissions.index')
            ->with(
                'success',
                count($result['deleted']).' permissions deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted permissions.
     *
     * Authorises each permission individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            Permission::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Permission $permission) => $this->authorize('restore', $permission)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('permissions.index')
            ->with(
                'success',
                count($result['restored']).' permissions restored.'
            );
    }

    /**
     * Sync the roles assigned to the specified permission.
     *
     * Validation and authorisation are handled upstream by
     * AssignPermissionRolesRequest.
     */
    public function assignRoles(
        AssignPermissionRolesRequest $request,
        Permission $permission
    ): JsonResponse|RedirectResponse {
        $permission = $this->management->assignRoles(
            $request,
            $permission
        );

        if ($request->wantsJson()) {
            return response()->json($permission);
        }

        return redirect()
            ->route(
                'permissions.edit',
                $permission->id
            )
            ->with(
                'success',
                'Roles assigned.'
            );
    }
}
