<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Services\Permissions\ManagementService;
use App\Services\Permissions\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PermissionMatrixController extends Controller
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
     * Display the permissions and roles assignment matrix.
     *
     * Authorises via the 'viewAny' policy before returning data.
     */
    public function index(): Response
    {
        $this->authorize(
            'viewAny',
            Permission::class
        );

        return Inertia::render(
            'Permissions/Matrix',
            $this->query->getMatrixData()
        );
    }

    /**
     * Update the assignment matrix in a single batch.
     *
     * Each row is individually authorised via the 'assign' policy before
     * any writes take place. All permissions are loaded in one query, and
     * a permission id that does not exist is rejected with a 404 before
     * anything is written.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'assignments' => [
                'required',
                'array',
            ],
            'assignments.*.permission_id' => [
                'required',
                'integer',
                'exists:permissions,id',
            ],
            'assignments.*.role_ids' => [
                'present',
                'array',
            ],
            'assignments.*.role_ids.*' => [
                'integer',
                'exists:roles,id',
            ],
        ]);

        $permissions = Permission::query()
            ->whereIn(
                'id',
                collect($validated['assignments'])->pluck('permission_id')
            )
            ->get()
            ->keyBy('id');

        foreach ($validated['assignments'] as $assignment) {
            $permission = $permissions->get($assignment['permission_id']);

            abort_if($permission === null, 404);

            $this->authorize(
                'assign',
                $permission
            );
        }

        $this->management->syncMatrix(
            $validated['assignments'],
            $request->user()
        );

        return redirect()
            ->back()
            ->with(
                'success',
                'Permissions updated.'
            );
    }
}
