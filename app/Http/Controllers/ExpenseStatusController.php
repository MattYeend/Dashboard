<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\ExpenseStatuses\ImportExpenseStatusRequest;
use App\Http\Requests\ExpenseStatuses\StoreExpenseStatusRequest;
use App\Http\Requests\ExpenseStatuses\UpdateExpenseStatusRequest;
use App\Models\ExpenseStatus;
use App\Services\ExpenseStatuses\ManagementService;
use App\Services\ExpenseStatuses\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseStatusController extends Controller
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
            ExpenseStatus::class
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
            'ExpenseStatuses/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new expense status.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            ExpenseStatus::class
        );

        return Inertia::render('ExpenseStatuses/Create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreExpenseStatusRequest.
     */
    public function store(StoreExpenseStatusRequest $request): JsonResponse|RedirectResponse
    {
        $expenseStatus = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($expenseStatus, 201);
        }

        return redirect()
            ->route(
                'expense-statuses.show',
                $expenseStatus->id
            )
            ->with(
                'success',
                'Expense status created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        ExpenseStatus $expenseStatus,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $expenseStatus
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $expenseStatus
            ),
            ['canEdit' => $request->user()->can('update', $expenseStatus)],
        );

        return Inertia::render(
            'ExpenseStatuses/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing expense status.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        ExpenseStatus $expenseStatus,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $expenseStatus
        );

        $data = $this->query->getById(
            $request->user(),
            $expenseStatus
        );

        return Inertia::render(
            'ExpenseStatuses/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateExpenseStatusRequest.
     */
    public function update(
        UpdateExpenseStatusRequest $request,
        ExpenseStatus $expenseStatus
    ): JsonResponse|RedirectResponse {
        $expenseStatus = $this->management->update(
            $request,
            $expenseStatus
        );

        if ($request->wantsJson()) {
            return response()->json($expenseStatus);
        }

        return redirect()
            ->route(
                'expense-statuses.show',
                $expenseStatus->id
            )
            ->with(
                'success',
                'Expense status updated.'
            );
    }

    /**
     * Soft delete an expense status.
     *
     * Authorises via the 'delete' policy before proceeding.
     *
     * System statuses are refused by the policy and again by the deleter service.
     */
    public function destroy(
        Request $request,
        ExpenseStatus $expenseStatus
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $expenseStatus
        );

        $this->management->destroy(
            $expenseStatus,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('expense-statuses.index')
            ->with(
                'success',
                'Expense status deleted.'
            );
    }

    /**
     * Restore a soft-deleted expense status.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $expenseStatus = ExpenseStatus::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $expenseStatus
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('expense-statuses.index')
            ->with(
                'success',
                'Expense status restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted expense status.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $expenseStatus = ExpenseStatus::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $expenseStatus
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('expense-statuses.index')
            ->with(
                'success',
                'Expense status permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple expense statuses.
     *
     * Authorises each expense status individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            ExpenseStatus::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (ExpenseStatus $expenseStatus) => $this->authorize('delete', $expenseStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('expense-statuses.index')
            ->with(
                'success',
                count($result['deleted']).' expense statuses deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted expense statuses.
     *
     * Authorises each expense status individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            ExpenseStatus::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (ExpenseStatus $expenseStatus) => $this->authorize('restore', $expenseStatus)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('expense-statuses.index')
            ->with(
                'success',
                count($result['restored']).' expense statuses restored.'
            );
    }

    /**
     * Import expense statuses from an uploaded CSV file.
     *
     * Authorisation is handled by ImportExpenseStatusRequest::authorize().
     */
    public function import(ImportExpenseStatusRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('expense-statuses.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export expense statuses matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            ExpenseStatus::class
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
     * Authorisation is handled by ImportExpenseStatusRequest::authorize().
     */
    public function importPreview(ImportExpenseStatusRequest $request): JsonResponse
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
            ExpenseStatus::class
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
