<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Categories\SetCategoryVisibility;
use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Categories\ImportCategoryRequest;
use App\Http\Requests\Categories\StoreCategoryRequest;
use App\Http\Requests\Categories\UpdateCategoryRequest;
use App\Models\Category;
use App\Services\Categories\ManagementService;
use App\Services\Categories\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CategoryController extends Controller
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
            Category::class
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
            'Categories/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new category.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(Request $request): Response
    {
        $this->authorize(
            'create',
            Category::class
        );

        return Inertia::render(
            'Categories/Create',
            array_merge(
                $this->query->getFormData(),
                [
                    'can_set_visibility' => $request->user()->can('publish knowledge base'),
                ],
            )
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreCategoryRequest.
     */
    public function store(
        StoreCategoryRequest $request,
        SetCategoryVisibility $setVisibility
    ): JsonResponse|RedirectResponse {
        $category = $this->management->store($request);

        $category = $setVisibility(
            $category,
            $request->user(),
            $request->validated('visibility')
        );

        if ($request->wantsJson()) {
            return response()->json($category, 201);
        }

        return redirect()
            ->route(
                'categories.show',
                $category->id
            )
            ->with(
                'success',
                'Category created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        Category $category,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $category
        );

        return Inertia::render(
            'Categories/Show',
            $this->query->getById(
                $request->user(),
                $category
            )
        );
    }

    /**
     * Show the form for editing an existing category.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        Category $category,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $category
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $category
            ),
            $this->query->getFormData($category->id),
            [
                'can_set_visibility' => $request->user()->can('setVisibility', $category),
            ],
        );

        return Inertia::render(
            'Categories/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateCategoryRequest.
     */
    public function update(
        UpdateCategoryRequest $request,
        Category $category,
        SetCategoryVisibility $setVisibility
    ): JsonResponse|RedirectResponse {
        $category = $this->management->update(
            $request,
            $category
        );

        $category = $setVisibility(
            $category,
            $request->user(),
            $request->validated('visibility')
        );

        if ($request->wantsJson()) {
            return response()->json($category);
        }

        return redirect()
            ->route(
                'categories.show',
                $category->id
            )
            ->with(
                'success',
                'Category updated.'
            );
    }

    /**
     * Soft delete a category.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        Category $category
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $category
        );

        $this->management->destroy(
            $category,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('categories.index')
            ->with(
                'success',
                'Category deleted.'
            );
    }

    /**
     * Restore a soft-deleted category.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $category = Category::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $category
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('categories.index')
            ->with(
                'success',
                'Category restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted category.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $category = Category::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $category
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('categories.index')
            ->with(
                'success',
                'Category permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple categories.
     *
     * Authorises each category individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            Category::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Category $category) => $this->authorize('delete', $category)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('categories.index')
            ->with(
                'success',
                count($result['deleted']).' categories deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted categories.
     *
     * Authorises each category individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            Category::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Category $category) => $this->authorize('restore', $category)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('categories.index')
            ->with(
                'success',
                count($result['restored']).' categories restored.'
            );
    }

    /**
     * Import categories from an uploaded CSV file.
     *
     * Authorisation is handled by ImportCategoryRequest::authorize().
     */
    public function import(ImportCategoryRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('categories.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export categories matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            Category::class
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
     * Authorisation is handled by ImportCategoryRequest::authorize().
     */
    public function importPreview(ImportCategoryRequest $request): JsonResponse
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
            Category::class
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
