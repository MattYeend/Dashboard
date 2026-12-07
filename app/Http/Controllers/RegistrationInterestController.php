<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\RegistrationInterests\StoreRegistrationInterestRequest;
use App\Models\RegistrationInterest;
use App\Services\RegistrationInterests\ManagementService;
use App\Services\RegistrationInterests\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RegistrationInterestController extends Controller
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
            RegistrationInterest::class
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
            'RegistrationInterests/Index',
            $data
        );
    }

    /**
     * Store a newly submitted registration interest.
     *
     * This is a public, unauthenticated endpoint. Validation is handled
     * upstream by StoreRegistrationInterestRequest, which authorises via its
     * own authorize() method (always true, since anyone may register
     * interest). No policy check is applied here, and no user account or
     * session is created. The route must be rate limited.
     */
    public function store(StoreRegistrationInterestRequest $request): RedirectResponse
    {
        $this->management->store($request);

        return redirect()
            ->route('register.thanks');
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        RegistrationInterest $registrationInterest,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $registrationInterest
        );

        $data = $this->query->getById(
            $request->user(),
            $registrationInterest
        );

        return Inertia::render(
            'RegistrationInterests/Show',
            $data
        );
    }

    /**
     * Soft delete a registration interest.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        RegistrationInterest $registrationInterest
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $registrationInterest
        );

        $this->management->destroy(
            $registrationInterest,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('registration-interests.index')
            ->with(
                'success',
                'Registration interest deleted.'
            );
    }

    /**
     * Restore a soft-deleted registration interest.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $registrationInterest = RegistrationInterest::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $registrationInterest
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('registration-interests.index')
            ->with(
                'success',
                'Registration interest restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted registration interest.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     *
     * Authorises via the 'forceDelete' policy before proceeding.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $registrationInterest = RegistrationInterest::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $registrationInterest
        );

        $this->management->forceDestroy(
            $registrationInterest,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('registration-interests.index')
            ->with(
                'success',
                'Registration interest permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple registration interests.
     *
     * Authorises each registration interest individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            RegistrationInterest::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (RegistrationInterest $registrationInterest) => $this->authorize('delete', $registrationInterest)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('registration-interests.index')
            ->with(
                'success',
                count($result['deleted']).' registration interests deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted registration interests.
     *
     * Authorises each registration interest individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            RegistrationInterest::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (RegistrationInterest $registrationInterest) => $this->authorize('restore', $registrationInterest)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('registration-interests.index')
            ->with(
                'success',
                count($result['restored']).' registration interests restored.'
            );
    }

    /**
     * Export registration interests matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            RegistrationInterest::class
        );

        return $this->management->export(
            $request->only([
                'search',
                'trashed',
            ])
        );
    }
}
