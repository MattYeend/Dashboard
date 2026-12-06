<?php

declare(strict_types=1);

namespace App\Http\Controllers;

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
     * Passes paginated categories to the Categories/Index Inertia page.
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
    public function create(): Response
    {
        $this->authorize(
            'create',
            Category::class
        );

        $data = $this->query->getFormData();

        return Inertia::render(
            'Categories/Create',
            $data
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation is handled upstream by StoreIndustryRequest.
     *
     * After storing, an audit log entry is written against the
     * authenticated user.
     */
    public function store(StoreCategoryRequest $request): JsonResponse|RedirectResponse
    {
        $category = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($category, 201);
        }

        return redirect()
            ->route(
                'categories.show',
                $category->id
            );
    }

    /**
     * Display the specified resource.
     *
     * Passes a single category to the Categories/Show Inertia page.
     *
     * Authorises via the 'view' and 'access' policies before rendering.
     */
    public function show(
        Category $category,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $category
        );

        $data = $this->query->getById(
            $request->user(),
            $category
        );

        return Inertia::render(
            'Categories/Show',
            $data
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
        );

        return Inertia::render(
            'Categories/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation is handled upstream by UpdateIndustryRequest, which also
     * implicitly authorises the operation via its authorize() method.
     *
     * After updating, an audit log entry is written against the authenticated
     * user.
     */
    public function update(
        UpdateCategoryRequest $request,
        Category $category
    ): JsonResponse|RedirectResponse {
        $category = $this->management->update(
            $request,
            $category
        );

        if ($request->wantsJson()) {
            return response()->json($category);
        }

        return redirect()
            ->route(
                'categories.show',
                $category->id
            );
    }

    /**
     * Remove the specified resource from storage.
     *
     * Authorises via the 'delete' policy before proceeding.
     *
     * The audit log entry is written before the deletion so that the
     * category instance is still fully accessible during logging.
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

        if (request()->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('categories.index');
    }

    /**
     * Restore a soft-deleted category.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     *
     * Authorises via the 'restore' policy before proceeding.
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

        if (request()->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('categories.index');
    }

    /**
     * Permanently delete a soft-deleted category.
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
        $category = Category::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $category
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if (request()->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('categories.index');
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
            ->route('categories.index');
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
            ->route('categories.index');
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

        return response()->json(
            $this->management->importer()->commit(
                $request->input('token'),
                $request->user()->id
            )
        );
    }
}
