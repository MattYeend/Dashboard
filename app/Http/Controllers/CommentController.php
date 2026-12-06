<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Comments\ImportCommentRequest;
use App\Http\Requests\Comments\StoreCommentRequest;
use App\Http\Requests\Comments\UpdateCommentRequest;
use App\Models\Comment;
use App\Services\Comments\CommentableTypeRegistryService;
use App\Services\Comments\ManagementService;
use App\Services\Comments\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CommentController extends Controller
{
    use AuthorizesRequests;

    /**
     * Inject the required services into the controller.
     */
    public function __construct(
        protected readonly ManagementService $management,
        protected readonly QueryService $query,
        protected readonly CommentableTypeRegistryService $registry,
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
            Comment::class
        );

        $data = $this->query->getPaginated(
            $request->user(),
            $request->only([
                'search',
                'sort_by',
                'sort_direction',
                'trashed',
                'per_page',
                'commentable_type',
                'commentable_id',
            ])
        );

        return Inertia::render(
            'Comments/Index',
            $data
        );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        Comment $comment,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $comment
        );

        $data = $this->query->getById(
            $request->user(),
            $comment
        );

        return Inertia::render(
            'Comments/Show',
            $data
        );
    }

    /**
     * Store a newly created comment.
     *
     * Validation and authorisation are handled upstream by
     * StoreCommentRequest.
     */
    public function store(StoreCommentRequest $request): JsonResponse|RedirectResponse
    {
        $comment = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($comment, 201);
        }

        return back()
            ->with(
                'success',
                'Comment added.'
            );
    }

    /**
     * Update the specified comment in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateCommentRequest.
     */
    public function update(
        UpdateCommentRequest $request,
        Comment $comment
    ): JsonResponse|RedirectResponse {
        $comment = $this->management->update(
            $request,
            $comment
        );

        if ($request->wantsJson()) {
            return response()->json($comment);
        }

        return back()
            ->with(
                'success',
                'Comment updated.'
            );
    }

    /**
     * Soft delete a comment.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        Comment $comment
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $comment
        );

        $this->management->destroy(
            $comment,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return back()
            ->with(
                'success',
                'Comment deleted.'
            );
    }

    /**
     * Restore a soft-deleted comment.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $comment = Comment::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $comment
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return back()
            ->with(
                'success',
                'Comment restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted comment.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $comment = Comment::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $comment
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return back()
            ->with(
                'success',
                'Comment permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple comments.
     *
     * Authorises each comment individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            Comment::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Comment $comment) => $this->authorize('delete', $comment)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return back()
            ->with(
                'success',
                count($result['deleted']).' comments deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted comments.
     *
     * Authorises each comment individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            Comment::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Comment $comment) => $this->authorize('restore', $comment)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return back()
            ->with(
                'success',
                count($result['restored']).' comments restored.'
            );
    }

    /**
     * Import comments from an uploaded CSV file.
     *
     * Authorisation is handled by ImportCommentRequest::authorize().
     */
    public function import(ImportCommentRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return back()
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export comments matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            Comment::class
        );

        return $this->management->export(
            $request->only([
                'search',
                'trashed',
                'commentable_type',
                'commentable_id',
            ])
        );
    }

    /**
     * Like the given comment for the currently authenticated user.
     *
     * Authorises via the 'view' policy on the comment itself, since
     * liking a comment requires being able to see it.
     */
    public function like(
        Comment $comment,
        Request $request
    ): RedirectResponse {
        $this->authorize(
            'view',
            $comment
        );

        $this->management->like(
            $comment,
            $request->user()
        );

        return back();
    }

    /**
     * Unlike the given comment for the currently authenticated user.
     *
     * Authorises via the 'view' policy on the comment itself, since
     * unliking a comment requires being able to see it.
     */
    public function unlike(
        Comment $comment,
        Request $request
    ): RedirectResponse {
        $this->authorize(
            'view',
            $comment
        );

        $this->management->unlike(
            $comment,
            $request->user()
        );

        return back();
    }

    /**
     * Get the list of selectable "owner" options for a given commentable type.
     *
     * Authorises via the 'viewAny' policy, as the options are only needed
     * when filtering or building a comment. The type is cast to a string so an array
     * query parameter cannot reach the QueryService.
     */
    public function commentableOptions(Request $request): JsonResponse
    {
        $this->authorize(
            'viewAny',
            Comment::class
        );

        $options = $this->query->getCommentableOptions(
            $request->string('type')->toString()
        );

        return response()->json($options);
    }

    /**
     * Parse and validate an uploaded CSV, returning a per-row preview
     * without persisting anything.
     *
     * Authorisation is handled by ImportCommentRequest::authorize().
     */
    public function importPreview(ImportCommentRequest $request): JsonResponse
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
            Comment::class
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
