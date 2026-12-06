<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Addresses\ImportAddressRequest;
use App\Http\Requests\Addresses\StoreAddressRequest;
use App\Http\Requests\Addresses\UpdateAddressRequest;
use App\Http\Requests\BulkIdsRequest;
use App\Models\Address;
use App\Services\Addresses\ManagementService;
use App\Services\Addresses\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AddressController extends Controller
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
            Address::class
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
            'Addresses/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new address.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            Address::class
        );

        return Inertia::render(
            'Addresses/Create',
            $this->query->getFormData()
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreAddressRequest.
     */
    public function store(StoreAddressRequest $request): JsonResponse|RedirectResponse
    {
        $address = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($address, 201);
        }

        return redirect()
            ->route(
                'addresses.show',
                $address->id
            )
            ->with(
                'success',
                'Address created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        Address $address,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $address
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $address
            ),
            ['canEdit' => $request->user()->can('update', $address)],
        );

        return Inertia::render(
            'Addresses/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing address.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        Address $address,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $address
        );

        $data = $this->query->getById(
            $request->user(),
            $address
        );

        return Inertia::render(
            'Addresses/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateAddressRequest.
     */
    public function update(
        UpdateAddressRequest $request,
        Address $address
    ): JsonResponse|RedirectResponse {
        $address = $this->management->update(
            $request,
            $address
        );

        if ($request->wantsJson()) {
            return response()->json($address);
        }

        return redirect()
            ->route(
                'addresses.show',
                $address->id
            )
            ->with(
                'success',
                'Address updated.'
            );
    }

    /**
     * Soft delete an address.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        Address $address
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $address
        );

        $this->management->destroy(
            $address,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('addresses.index')
            ->with(
                'success',
                'Address deleted.'
            );
    }

    /**
     * Restore a soft-deleted address.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $address = Address::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $address
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('addresses.index')
            ->with(
                'success',
                'Address restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted address.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $address = Address::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $address
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('addresses.index')
            ->with(
                'success',
                'Address permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple addresses.
     *
     * Authorises each address individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            Address::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Address $address) => $this->authorize('delete', $address)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('addresses.index')
            ->with(
                'success',
                count($result['deleted']).' addresses deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted addresses.
     *
     * Authorises each address individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            Address::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Address $address) => $this->authorize('restore', $address)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('addresses.index')
            ->with(
                'success',
                count($result['restored']).' addresses restored.'
            );
    }

    /**
     * Get the list of selectable "owner" options for a given addressable type.
     *
     * Authorises via the 'create' policy, as the options are only needed
     * when building a address. The type is cast to a string so an array
     * query parameter cannot reach the QueryService.
     */
    public function addressableOptions(Request $request): JsonResponse
    {
        $this->authorize(
            'create',
            Address::class
        );

        $options = $this->query->getAddressableOptions(
            $request->string('type')->toString()
        );

        return response()->json($options);
    }

    /**
     * Import addresses from an uploaded CSV file.
     *
     * Authorisation is handled by ImportAddressRequest::authorize().
     */
    public function import(ImportAddressRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('addresses.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export addresses matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            Address::class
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
     * Authorisation is handled by ImportAddressRequest::authorize().
     */
    public function importPreview(ImportAddressRequest $request): JsonResponse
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
            Address::class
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
