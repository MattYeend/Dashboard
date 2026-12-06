<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Labels\ImportLabelRequest;
use App\Http\Requests\Labels\StoreLabelRequest;
use App\Http\Requests\Labels\UpdateLabelRequest;
use App\Models\Label;
use App\Services\Labels\ManagementService;
use App\Services\Labels\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LabelController extends Controller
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
            Label::class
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
            'Labels/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new label.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            Label::class
        );

        return Inertia::render('Labels/Create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreLabelRequest.
     */
    public function store(StoreLabelRequest $request): JsonResponse|RedirectResponse
    {
        $label = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($label, 201);
        }

        return redirect()
            ->route(
                'labels.show',
                $label->id
            )
            ->with(
                'success',
                'Label created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        Label $label,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $label
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $label
            ),
            ['canEdit' => $request->user()->can('update', $label)],
        );

        return Inertia::render(
            'Labels/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing label.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        Label $label,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $label
        );

        $data = $this->query->getById(
            $request->user(),
            $label
        );

        return Inertia::render(
            'Labels/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateLabelRequest.
     */
    public function update(
        UpdateLabelRequest $request,
        Label $label
    ): JsonResponse|RedirectResponse {
        $label = $this->management->update(
            $request,
            $label
        );

        if ($request->wantsJson()) {
            return response()->json($label);
        }

        return redirect()
            ->route(
                'labels.show',
                $label->id
            )
            ->with(
                'success',
                'Label updated.'
            );
    }

    /**
     * Soft delete a label.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        Label $label
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $label
        );

        $this->management->destroy(
            $label,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('labels.index')
            ->with(
                'success',
                'Label deleted.'
            );
    }

    /**
     * Restore a soft-deleted label.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $label = Label::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $label
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('labels.index')
            ->with(
                'success',
                'Label restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted label.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $label = Label::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $label
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('labels.index')
            ->with(
                'success',
                'Label permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple labels.
     *
     * Authorises each label individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            Label::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Label $label) => $this->authorize('delete', $label)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('labels.index')
            ->with(
                'success',
                count($result['deleted']).' labels deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted labels.
     *
     * Authorises each label individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            Label::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Label $label) => $this->authorize('restore', $label)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('labels.index')
            ->with(
                'success',
                count($result['restored']).' labels restored.'
            );
    }

    /**
     * Import labels from an uploaded CSV file.
     *
     * Authorisation is handled by ImportLabelRequest::authorize().
     */
    public function import(ImportLabelRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('labels.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export labels matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            Label::class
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
     * Authorisation is handled by ImportLabelRequest::authorize().
     */
    public function importPreview(ImportLabelRequest $request): JsonResponse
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
            Label::class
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
