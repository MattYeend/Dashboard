<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Users\ImportUserRequest;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Models\User;
use App\Services\Impersonation\ManagementService as ImpersonationManagementService;
use App\Services\Users\ManagementService;
use App\Services\Users\QueryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserController extends Controller
{
    use AuthorizesRequests;

    /**
     * Inject the required services into the controller.
     */
    public function __construct(
        protected readonly ManagementService $management,
        protected readonly QueryService $query,
        protected readonly ImpersonationManagementService $impersonation,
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
            User::class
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
            'Users/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new user.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            User::class
        );

        return Inertia::render(
            'Users/Create',
            [
                'availableRoles' => User::FUNCTIONAL_ROLES,
                'availableLocales' => User::LOCALES,
            ]
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreUserRequest.
     */
    public function store(StoreUserRequest $request): JsonResponse|RedirectResponse
    {
        $user = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($user, 201);
        }

        return redirect()
            ->route(
                'users.show',
                $user->id
            )
            ->with(
                'success',
                'User created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        User $user,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $user
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $user
            ),
            ['canEdit' => $request->user()->can('update', $user)],
        );

        return Inertia::render(
            'Users/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing user.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        User $user,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $user
        );

        $data = $this->query->getById(
            $request->user(),
            $user
        );

        return Inertia::render(
            'Users/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateUserRequest.
     */
    public function update(
        UpdateUserRequest $request,
        User $user
    ): JsonResponse|RedirectResponse {
        $user = $this->management->update(
            $request,
            $user
        );

        if ($request->wantsJson()) {
            return response()->json($user);
        }

        return redirect()
            ->route(
                'users.show',
                $user->id
            )
            ->with(
                'success',
                'User updated.'
            );
    }

    /**
     * Soft delete an user.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        User $user
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $user
        );

        $this->management->destroy(
            $user,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('users.index')
            ->with(
                'success',
                'User deleted.'
            );
    }

    /**
     * Restore a soft-deleted user.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $user = User::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $user
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('users.index')
            ->with(
                'success',
                'User restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted user.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $user = User::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $user
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('users.index')
            ->with(
                'success',
                'User permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple users.
     *
     * Authorises each user individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            User::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (User $user) => $this->authorize('delete', $user)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('users.index')
            ->with(
                'success',
                count($result['deleted']).' users deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted users.
     *
     * Authorises each user individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            User::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (User $user) => $this->authorize('restore', $user)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('users.index')
            ->with(
                'success',
                count($result['restored']).' users restored.'
            );
    }

    /**
     * Start impersonating the specified user.
     *
     * Authorises via the 'impersonate' policy before proceeding.
     *
     * ManagementService::start() enforces that the actor and target share
     * an active organisation membership. A RuntimeException means that
     * boundary was violated, so it is surfaced as a 403 rather than an
     * unhandled 500.
     */
    public function impersonate(
        User $user,
        Request $request
    ): RedirectResponse {
        $this->authorize(
            'impersonate',
            $user
        );

        try {
            $this->impersonation->start(
                $request->user(),
                $user
            );
        } catch (RuntimeException $e) {
            abort(403, $e->getMessage());
        }

        return redirect()
            ->route('dashboard')
            ->with(
                'success',
                'You are now impersonating '.$user->name.'.'
            );
    }

    /**
     * Stop the current impersonation session and restore the original
     * actor's identity.
     *
     * Guarded by session state rather than a policy, since the impersonated
     * user will not hold the 'impersonate users' permission themselves.
     */
    public function stopImpersonating(Request $request): RedirectResponse
    {
        abort_unless(
            $this->impersonation->isImpersonating(),
            403
        );

        $this->impersonation->stop($request->user());

        return redirect()
            ->route('users.index')
            ->with(
                'success',
                'Impersonation ended.'
            );
    }

    /**
     * Get a lightweight list of users matching a search term, for use in
     * "@mention" autocomplete pickers.
     *
     * The search term is validated and its LIKE wildcards are escaped, so
     * a user cannot widen the match with '%' or '_'.
     */
    public function mentionable(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => [
                'nullable',
                'string',
                'max:100',
            ],
        ]);

        $search = (string) ($validated['search'] ?? '');
        $escaped = addcslashes($search, '\\%_');

        $users = User::query()
            ->when(
                $search !== '',
                fn (Builder $query) => $query->where('name', 'like', "%{$escaped}%")
            )
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name']);

        return response()->json($users);
    }

    /**
     * Import users from an uploaded CSV file.
     *
     * Authorisation is handled by ImportUserRequest::authorize().
     */
    public function import(ImportUserRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('users.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export users matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            User::class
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
     * Authorisation is handled by ImportUserRequest::authorize().
     */
    public function importPreview(ImportUserRequest $request): JsonResponse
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
            User::class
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
        } catch (RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()
            ->json($result);
    }
}
