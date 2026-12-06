<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Industries\ImportIndustryRequest;
use App\Http\Requests\Industries\StoreIndustryRequest;
use App\Http\Requests\Industries\UpdateIndustryRequest;
use App\Models\Industry;
use App\Services\Industries\ManagementService;
use App\Services\Industries\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IndustryController extends Controller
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
            Industry::class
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
            'Industries/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new industry.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            Industry::class
        );

        return Inertia::render(
            'Industries/Create',
            $this->query->getFormData()
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreIndustryRequest.
     */
    public function store(StoreIndustryRequest $request): JsonResponse|RedirectResponse
    {
        $industry = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($industry, 201);
        }

        return redirect()
            ->route(
                'industries.show',
                $industry->id
            )
            ->with(
                'success',
                'Industry created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        Industry $industry,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $industry
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $industry
            ),
            ['canEdit' => $request->user()->can('update', $industry)],
        );

        return Inertia::render(
            'Industries/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing industry.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        Industry $industry,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $industry
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $industry
            ),
            $this->query->getFormData(),
        );

        return Inertia::render(
            'Industries/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateIndustryRequest.
     */
    public function update(
        UpdateIndustryRequest $request,
        Industry $industry
    ): JsonResponse|RedirectResponse {
        $industry = $this->management->update(
            $request,
            $industry
        );

        if ($request->wantsJson()) {
            return response()->json($industry);
        }

        return redirect()
            ->route(
                'industries.show',
                $industry->id
            )
            ->with(
                'success',
                'Industry updated.'
            );
    }

    /**
     * Soft delete an industry.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        Industry $industry
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $industry
        );

        $this->management->destroy(
            $industry,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('industries.index')
            ->with(
                'success',
                'Industry deleted.'
            );
    }

    /**
     * Restore a soft-deleted industry.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $industry = Industry::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $industry
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('industries.index')
            ->with(
                'success',
                'Industry restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted industry.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $industry = Industry::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $industry
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('industries.index')
            ->with(
                'success',
                'Industry permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple industries.
     *
     * Authorises each industry individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            Industry::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Industry $industry) => $this->authorize('delete', $industry)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('industries.index')
            ->with(
                'success',
                count($result['deleted']).' industries deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted industries.
     *
     * Authorises each industry individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            Industry::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Industry $industry) => $this->authorize('restore', $industry)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('industries.index')
            ->with(
                'success',
                count($result['restored']).' industries restored.'
            );
    }

    /**
     * Import industries from an uploaded CSV file.
     *
     * Authorisation is handled by ImportIndustryRequest::authorize().
     */
    public function import(ImportIndustryRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('industries.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export industries matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            Industry::class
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
     * Authorisation is handled by ImportIndustryRequest::authorize().
     */
    public function importPreview(ImportIndustryRequest $request): JsonResponse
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
            Industry::class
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
