<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Tags\ImportTagRequest;
use App\Http\Requests\Tags\StoreTagRequest;
use App\Http\Requests\Tags\UpdateTagRequest;
use App\Models\Tag;
use App\Services\Tags\ManagementService;
use App\Services\Tags\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TagController extends Controller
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
            Tag::class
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
            'Tags/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new tag.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            Tag::class
        );

        return Inertia::render('Tags/Create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreTagRequest.
     */
    public function store(StoreTagRequest $request): JsonResponse|RedirectResponse
    {
        $tag = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($tag, 201);
        }

        return redirect()
            ->route(
                'tags.show',
                $tag->id
            )
            ->with(
                'success',
                'Tag created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        Tag $tag,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $tag
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $tag
            ),
            ['canEdit' => $request->user()->can('update', $tag)],
        );

        return Inertia::render(
            'Tags/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing tag.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        Tag $tag,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $tag
        );

        $data = $this->query->getById(
            $request->user(),
            $tag
        );

        return Inertia::render(
            'Tags/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateTagRequest.
     */
    public function update(
        UpdateTagRequest $request,
        Tag $tag
    ): JsonResponse|RedirectResponse {
        $tag = $this->management->update(
            $request,
            $tag
        );

        if ($request->wantsJson()) {
            return response()->json($tag);
        }

        return redirect()
            ->route(
                'tags.show',
                $tag->id
            )
            ->with(
                'success',
                'Tag updated.'
            );
    }

    /**
     * Soft delete a tag.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        Tag $tag
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $tag
        );

        $this->management->destroy(
            $tag,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('tags.index')
            ->with(
                'success',
                'Tag deleted.'
            );
    }

    /**
     * Restore a soft-deleted tag.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $tag = Tag::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $tag
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('tags.index')
            ->with(
                'success',
                'Tag restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted tag.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $tag = Tag::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $tag
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('tags.index')
            ->with(
                'success',
                'Tag permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple tags.
     *
     * Authorises each tag individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            Tag::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Tag $tag) => $this->authorize('delete', $tag)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('tags.index')
            ->with(
                'success',
                count($result['deleted']).' tags deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted tags.
     *
     * Authorises each tag individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            Tag::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Tag $tag) => $this->authorize('restore', $tag)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('tags.index')
            ->with(
                'success',
                count($result['restored']).' tags restored.'
            );
    }

    /**
     * Import tags from an uploaded CSV file.
     *
     * Authorisation is handled by ImportTagRequest::authorize().
     */
    public function import(ImportTagRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('tags.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export tags matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            Tag::class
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
     * Authorisation is handled by ImportTagRequest::authorize().
     */
    public function importPreview(ImportTagRequest $request): JsonResponse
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
            Tag::class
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
