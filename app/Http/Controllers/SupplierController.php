<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Suppliers\ImportSupplierRequest;
use App\Http\Requests\Suppliers\StoreSupplierRequest;
use App\Http\Requests\Suppliers\UpdateSupplierRequest;
use App\Models\Supplier;
use App\Services\Suppliers\FormatterService;
use App\Services\Suppliers\ManagementService;
use App\Services\Suppliers\QueryService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupplierController extends Controller
{
    use AuthorizesRequests;

    /**
     * Inject the required services into the controller.
     */
    public function __construct(
        protected readonly ManagementService $management,
        protected readonly QueryService $query,
        protected readonly FormatterService $formatter,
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
            Supplier::class
        );

        $data = $this->query->getPaginated(
            $request->user(),
            $this->filters(
                $request,
                [
                    'search',
                    'sort_by',
                    'sort_direction',
                    'trashed',
                    'per_page',
                ]
            )
        );

        return Inertia::render(
            'Suppliers/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new supplier.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            Supplier::class
        );

        return Inertia::render(
            'Suppliers/Create',
            $this->query->getFormData()
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreSupplierRequest.
     */
    public function store(StoreSupplierRequest $request): JsonResponse|RedirectResponse
    {
        $supplier = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json(
                $this->formatter->format($supplier),
                201
            );
        }

        return redirect()
            ->route(
                'suppliers.show',
                $supplier->id
            )
            ->with(
                'success',
                'Supplier created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        Supplier $supplier,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $supplier
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $supplier
            ),
            ['canEdit' => $request->user()->can('update', $supplier)],
        );

        return Inertia::render(
            'Suppliers/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing supplier.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        Supplier $supplier,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $supplier
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $supplier
            ),
            $this->query->getFormData(),
        );

        return Inertia::render(
            'Suppliers/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateSupplierRequest.
     */
    public function update(
        UpdateSupplierRequest $request,
        Supplier $supplier
    ): JsonResponse|RedirectResponse {
        $supplier = $this->management->update(
            $request,
            $supplier
        );

        if ($request->wantsJson()) {
            return response()->json(
                $this->formatter->format($supplier)
            );
        }

        return redirect()
            ->route(
                'suppliers.show',
                $supplier->id
            )
            ->with(
                'success',
                'Supplier updated.'
            );
    }

    /**
     * Soft delete a supplier.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        Supplier $supplier
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $supplier
        );

        $this->management->destroy(
            $supplier,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('suppliers.index')
            ->with(
                'success',
                'Supplier deleted.'
            );
    }

    /**
     * Restore a soft-deleted supplier.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default. The tenant scope still applies.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $supplier = Supplier::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $supplier
        );

        $this->management->restore(
            $supplier,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('suppliers.index')
            ->with(
                'success',
                'Supplier restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted supplier.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $supplier = Supplier::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $supplier
        );

        $this->management->forceDelete(
            $supplier,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('suppliers.index')
            ->with(
                'success',
                'Supplier permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple suppliers.
     *
     * Authorises each supplier individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            Supplier::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Supplier $supplier) => $this->authorize('delete', $supplier)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('suppliers.index')
            ->with(
                'success',
                count($result['deleted']).' suppliers deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted suppliers.
     *
     * Authorises each supplier individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            Supplier::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Supplier $supplier) => $this->authorize('restore', $supplier)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('suppliers.index')
            ->with(
                'success',
                count($result['restored']).' suppliers restored.'
            );
    }

    /**
     * Import suppliers from an uploaded CSV in one step.
     *
     * Validation and authorisation are handled upstream by
     * ImportSupplierRequest.
     */
    public function import(ImportSupplierRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('suppliers.index')
            ->with('import_result', $result);
    }

    /**
     * Export suppliers matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): StreamedResponse
    {
        $this->authorize(
            'export',
            Supplier::class
        );

        return $this->management->export(
            $this->filters(
                $request,
                [
                    'search',
                    'trashed',
                ]
            ),
            $request->user()
        );
    }

    /**
     * Parse and validate an uploaded CSV, returning a per-row preview
     * without persisting anything.
     *
     * Authorisation is handled by ImportSupplierRequest::authorize().
     */
    public function importPreview(ImportSupplierRequest $request): JsonResponse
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
            Supplier::class
        );

        $validated = $request->validate([
            'token' => [
                'required',
                'uuid',
            ],
        ]);

        try {
            $result = $this->management->importer()->commit(
                $validated['token'],
                $request->user()->id
            );
        } catch (QueryException $e) {
            // QueryException is a RuntimeException: never echo SQL to the client.
            throw $e;
        } catch (RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()
            ->json($result);
    }

    /**
     * Read the allowed query filters, discarding anything that is not a string.
     *
     * @param  array<int, string>  $keys
     * @return array<string, string>
     */
    private function filters(
        Request $request,
        array $keys
    ): array {
        return array_filter(
            $request->only($keys),
            'is_string'
        );
    }
}
