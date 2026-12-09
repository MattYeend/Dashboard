<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Posts\ApplyPostVisibility;
use App\Actions\Posts\PublishPost;
use App\Actions\Posts\UnpublishPost;
use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Posts\ImportPostRequest;
use App\Http\Requests\Posts\StorePostRequest;
use App\Http\Requests\Posts\UpdatePostRequest;
use App\Models\Post;
use App\Services\Posts\ManagementService;
use App\Services\Posts\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PostController extends Controller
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
            Post::class
        );

        $data = $this->query->getPaginated(
            $request->user(),
            $request->only([
                'search',
                'sort_by',
                'sort_direction',
                'trashed',
                'per_page',
                'visibility',
                'is_faq',
            ])
        );

        return Inertia::render(
            'Posts/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new post.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(Request $request): Response
    {
        $this->authorize(
            'create',
            Post::class
        );

        return Inertia::render(
            'Posts/Create',
            array_merge(
                $this->query->getFormData(),
                [
                    'can_publish' => $request->user()->can('publish knowledge base'),
                ],
            )
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StorePostRequest.
     */
    public function store(
        StorePostRequest $request,
        ApplyPostVisibility $applyVisibility
    ): JsonResponse|RedirectResponse {
        $post = $this->management->store($request);

        $applyVisibility(
            $post,
            $request->user(),
            $request->validated('visibility')
        );

        if ($request->wantsJson()) {
            return response()->json($post, 201);
        }

        return redirect()
            ->route(
                'posts.show',
                $post->id
            )
            ->with(
                'success',
                'Post created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        Post $post,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $post
        );

        return Inertia::render(
            'Posts/Show',
            $this->query->getById(
                $request->user(),
                $post
            )
        );
    }

    /**
     * Show the form for editing an existing post.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        Post $post,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $post
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $post
            ),
            $this->query->getFormData(),
        );

        return Inertia::render(
            'Posts/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdatePostRequest.
     */
    public function update(
        UpdatePostRequest $request,
        Post $post,
        ApplyPostVisibility $applyVisibility
    ): JsonResponse|RedirectResponse {
        $post = $this->management->update(
            $request,
            $post
        );

        $applyVisibility(
            $post,
            $request->user(),
            $request->validated('visibility')
        );

        if ($request->wantsJson()) {
            return response()->json($post);
        }

        return redirect()
            ->route(
                'posts.show',
                $post->id
            )
            ->with(
                'success',
                'Post updated.'
            );
    }

    /**
     * Soft delete a post.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        Post $post
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $post
        );

        $this->management->destroy(
            $post,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('posts.index')
            ->with(
                'success',
                'Post deleted.'
            );
    }

    /**
     * Restore a soft-deleted post.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $post = Post::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $post
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('posts.index')
            ->with(
                'success',
                'Post restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted post.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $post = Post::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $post
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('posts.index')
            ->with(
                'success',
                'Post permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple posts.
     *
     * Authorises each post individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            Post::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Post $post) => $this->authorize('delete', $post)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('posts.index')
            ->with(
                'success',
                count($result['deleted']).' posts deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted posts.
     *
     * Authorises each post individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            Post::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Post $post) => $this->authorize('restore', $post)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('posts.index')
            ->with(
                'success',
                count($result['restored']).' posts restored.'
            );
    }

    /**
     * Like the given post for the currently authenticated user.
     *
     * Authorises via the 'view' policy, since liking requires being
     * able to see the post in the first place.
     */
    public function like(
        Post $post,
        Request $request
    ): RedirectResponse {
        $this->authorize(
            'view',
            $post
        );

        $this->management->like(
            $post,
            $request->user()
        );

        return back();
    }

    /**
     * Unlike the given post for the currently authenticated user.
     *
     * Authorises via the 'view' policy, since unliking requires being
     * able to see the post in the first place.
     */
    public function unlike(
        Post $post,
        Request $request
    ): RedirectResponse {
        $this->authorize(
            'view',
            $post
        );

        $this->management->unlike(
            $post,
            $request->user()
        );

        return back();
    }

    /**
     * Import posts from an uploaded CSV file.
     *
     * Authorisation is handled by ImportPostRequest::authorize().
     */
    public function import(ImportPostRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('posts.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export posts matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            Post::class
        );

        return $this->management->export(
            $request->only([
                'search',
                'trashed',
                'visibility',
                'is_faq',
            ])
        );
    }

    /**
     * Parse and validate an uploaded CSV, returning a per-row preview
     * without persisting anything.
     *
     * Authorisation is handled by ImportPostRequest::authorize().
     */
    public function importPreview(ImportPostRequest $request): JsonResponse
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
            Post::class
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

    /**
     * Publish a post as a public knowledge base article.
     *
     * Authorises via the 'publish' policy before proceeding.
     */
    public function publish(
        Request $request,
        Post $post,
        PublishPost $action
    ): RedirectResponse {
        $this->authorize(
            'publish',
            $post
        );

        $action(
            $post,
            $request->user()
        );

        return back()
            ->with(
                'success',
                'Article published.'
            );
    }

    /**
     * Unpublish a knowledge base article, making it internal again.
     *
     * Authorises via the 'publish' policy before proceeding.
     */
    public function unpublish(
        Request $request,
        Post $post,
        UnpublishPost $action
    ): RedirectResponse {
        $this->authorize(
            'publish',
            $post
        );

        $action(
            $post,
            $request->user()
        );

        return back()
            ->with(
                'success',
                'Article unpublished.'
            );
    }
}
