<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Expenses\ImportExpenseRequest;
use App\Http\Requests\Expenses\RejectExpenseRequest;
use App\Http\Requests\Expenses\StoreExpenseRequest;
use App\Http\Requests\Expenses\UpdateExpenseRequest;
use App\Models\Expense;
use App\Services\Expenses\ManagementService;
use App\Services\Expenses\QueryService;
use App\Services\Expenses\TransitionService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseController extends Controller
{
    use AuthorizesRequests;

    /**
     * Inject the required services into the controller.
     */
    public function __construct(
        protected readonly ManagementService $management,
        protected readonly QueryService $query,
        protected readonly TransitionService $transitions,
    ) {}

    /**
     * Display a listing of the resource.
     *
     * Authorises via the 'viewAny' policy before returning data.
     */
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Expense::class);

        $data = $this->query->getPaginated(
            $request->user(),
            $request->only([
                'search',
                'status_id',
                'category',
                'supplier_id',
                'purchase_order_id',
                'sort_by',
                'sort_direction',
                'trashed',
                'per_page',
            ])
        );

        return Inertia::render('Expenses/Index', $data);
    }

    /**
     * Show the form for creating a new expense.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize('create', Expense::class);

        return Inertia::render(
            'Expenses/Create',
            $this->query->getFormData()
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreExpenseRequest.
     */
    public function store(StoreExpenseRequest $request): JsonResponse|RedirectResponse
    {
        $expense = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($expense, 201);
        }

        return redirect()
            ->route('expenses.show', $expense->id)
            ->with('success', 'Expense created.');
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        Expense $expense,
        Request $request
    ): Response {
        $this->authorize('view', $expense);

        return Inertia::render(
            'Expenses/Show',
            $this->query->getById(
                $request->user(),
                $expense
            )
        );
    }

    /**
     * Show the form for editing an existing expense.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        Expense $expense,
        Request $request
    ): Response {
        $this->authorize('update', $expense);

        $this->management->assertEditable($expense);

        $data = $this->query->getById($request->user(), $expense);

        return Inertia::render('Expenses/Edit', $data);
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateExpenseRequest.
     */
    public function update(
        UpdateExpenseRequest $request,
        Expense $expense
    ): JsonResponse|RedirectResponse {
        $expense = $this->management->update($request, $expense);

        if ($request->wantsJson()) {
            return response()->json($expense);
        }

        return redirect()
            ->route('expenses.show', $expense->id)
            ->with('success', 'Expense updated.');
    }

    /**
     * Soft delete an expense.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        Expense $expense
    ): JsonResponse|RedirectResponse {
        $this->authorize('delete', $expense);

        $this->management->destroy($expense, $request->user());

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('expenses.index')
            ->with('success', 'Expense deleted.');
    }

    /**
     * Restore a soft-deleted expense.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $expense = Expense::onlyTrashed()->findOrFail($id);

        $this->authorize('restore', $expense);

        $this->management->restore($id, $request->user());

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('expenses.index')
            ->with('success', 'Expense restored.');
    }

    /**
     * Permanently delete a soft-deleted expense.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $expense = Expense::onlyTrashed()->findOrFail($id);

        $this->authorize('forceDelete', $expense);

        $this->management->forceDelete($id, $request->user());

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('expenses.index')
            ->with('success', 'Expense permanently deleted.');
    }

    /**
     * Bulk soft-delete multiple expenses.
     *
     * Authorises each expense individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize('bulkDelete', Expense::class);

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Expense $expense) => $this->authorize('delete', $expense)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('expenses.index')
            ->with('success', count($result['deleted']).' expenses deleted.');
    }

    /**
     * Bulk restore multiple soft-deleted expenses.
     *
     * Authorises each expense individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize('bulkRestore', Expense::class);

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Expense $expense) => $this->authorize('restore', $expense)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('expenses.index')
            ->with('success', count($result['restored']).' expenses restored.');
    }

    /**
     * Import expenses from an uploaded CSV in one step.
     *
     * Validation and authorisation are handled upstream by
     * ImportExpenseRequest.
     */
    public function import(ImportExpenseRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('expenses.index')
            ->with('import_result', $result);
    }

    /**
     * Export expenses matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize('export', Expense::class);

        return $this->management->export(
            $request->only([
                'search',
                'status_id',
                'category',
                'supplier_id',
                'purchase_order_id',
                'trashed',
            ]),
            $request->user()
        );
    }

    /**
     * Parse and validate an uploaded CSV, returning a per-row preview
     * without persisting anything.
     *
     * Authorisation is handled by ImportExpenseRequest::authorize().
     */
    public function importPreview(ImportExpenseRequest $request): JsonResponse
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
        $this->authorize('import', Expense::class);

        $request->validate([
            'token' => ['required', 'uuid'],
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

        return response()->json($result);
    }

    /**
     * Submit an expense for approval.
     */
    public function submit(
        Request $request,
        Expense $expense
    ): JsonResponse|RedirectResponse {
        $this->authorize('submit', $expense);

        return $this->transitioned(
            $request,
            $this->transitions->submit($expense, $request->user()),
            'Expense submitted.'
        );
    }

    /**
     * Approve a submitted expense.
     */
    public function approve(
        Request $request,
        Expense $expense
    ): JsonResponse|RedirectResponse {
        $this->authorize('approve', $expense);

        return $this->transitioned(
            $request,
            $this->transitions->approve($expense, $request->user()),
            'Expense approved.'
        );
    }

    /**
     * Reject a submitted expense.
     *
     * Validation and authorisation are handled upstream by
     * RejectExpenseRequest.
     */
    public function reject(
        RejectExpenseRequest $request,
        Expense $expense
    ): JsonResponse|RedirectResponse {
        return $this->transitioned(
            $request,
            $this->transitions->reject($expense, $request->user(), $request->validated('reason')),
            'Expense rejected.'
        );
    }

    /**
     * Mark an approved expense as reimbursed.
     */
    public function reimburse(
        Request $request,
        Expense $expense
    ): JsonResponse|RedirectResponse {
        $this->authorize('reimburse', $expense);

        return $this->transitioned(
            $request,
            $this->transitions->reimburse($expense, $request->user()),
            'Expense reimbursed.'
        );
    }

    /**
     * Build the response shared by the workflow actions.
     */
    private function transitioned(
        Request $request,
        Expense $expense,
        string $message
    ): JsonResponse|RedirectResponse {
        if ($request->wantsJson()) {
            return response()->json([
                'id' => $expense->id,
                'status_id' => $expense->status_id,
            ]);
        }

        return back()->with('success', $message);
    }
}
