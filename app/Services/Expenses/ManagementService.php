<?php

declare(strict_types=1);

namespace App\Services\Expenses;

use App\Http\Requests\Expenses\ImportExpenseRequest;
use App\Http\Requests\Expenses\StoreExpenseRequest;
use App\Http\Requests\Expenses\UpdateExpenseRequest;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManagementService
{
    /**
     * Inject the required services into the management service.
     */
    public function __construct(
        protected readonly CreatorService $creator,
        protected readonly UpdaterService $updater,
        protected readonly DeleterService $destructor,
        protected readonly RestorerService $restorer,
        protected readonly ImporterService $importer,
        protected readonly ExporterService $exporter,
        protected readonly ActiveCheckerService $activeChecker,
    ) {}

    /**
     * Create a new expense.
     */
    public function store(StoreExpenseRequest $request): Expense
    {
        return $this->creator->create(
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Refuse the edit form for an expense that is no longer editable.
     *
     * A Super Admin gate bypass skips the policy, so the workflow rule is
     * enforced here as well.
     *
     * @throws AuthorizationException
     */
    public function assertEditable(Expense $expense): void
    {
        if (! $this->activeChecker->isEditable($expense)) {
            throw new AuthorizationException('Only draft or rejected expenses can be edited.');
        }
    }

    /**
     * Update an existing expense.
     */
    public function update(
        UpdateExpenseRequest $request,
        Expense $expense
    ): Expense {
        return $this->updater->update(
            $expense,
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Soft delete an expense.
     */
    public function destroy(
        Expense $expense,
        User $actor
    ): void {
        $this->destructor->delete($expense, $actor->id);
    }

    /**
     * Restore a soft-deleted expense.
     */
    public function restore(
        int $id,
        User $actor
    ): Expense {
        $expense = Expense::onlyTrashed()->findOrFail($id);

        return $this->restorer->restore($expense, $actor->id);
    }

    /**
     * Force delete an expense, permanently removing it from the database.
     */
    public function forceDelete(
        int $id,
        User $actor
    ): void {
        $expense = Expense::onlyTrashed()->findOrFail($id);

        $this->destructor->forceDelete($expense, $actor->id);
    }

    /**
     * Bulk restore expenses.
     *
     * All or nothing: a failed authorisation rolls the batch back.
     *
     * @param  array<int, int>  $ids
     * @return array{restored: array<int, int>, skipped: array<int, int>}
     */
    public function bulkRestore(
        array $ids,
        User $actor,
        callable $authoriseCallback
    ): array {
        return DB::transaction(function () use ($ids, $actor, $authoriseCallback): array {
            $requestedIds = collect($ids)->map(fn ($id): int => (int) $id)->unique()->values();

            $expenses = Expense::onlyTrashed()
                ->whereIn('id', $requestedIds)
                ->orderBy('id')
                ->get();

            $restored = [];

            foreach ($expenses as $expense) {
                /** @var Expense $expense */
                $authoriseCallback($expense);
                $this->restorer->restore($expense, $actor->id);
                $restored[] = $expense->id;
            }

            return [
                'restored' => $restored,
                'skipped' => $requestedIds->diff($restored)->values()->all(),
            ];
        });
    }

    /**
     * Bulk soft delete expenses.
     *
     * All or nothing: a failed authorisation rolls the batch back.
     *
     * @param  array<int, int>  $ids
     * @return array{deleted: array<int, int>, skipped: array<int, int>}
     */
    public function bulkDelete(
        array $ids,
        User $actor,
        callable $authoriseCallback
    ): array {
        return DB::transaction(function () use ($ids, $actor, $authoriseCallback): array {
            $requestedIds = collect($ids)->map(fn ($id): int => (int) $id)->unique()->values();

            $expenses = Expense::query()
                ->whereIn('id', $requestedIds)
                ->orderBy('id')
                ->get();

            $deleted = [];

            foreach ($expenses as $expense) {
                /** @var Expense $expense */
                $authoriseCallback($expense);
                $this->destructor->delete($expense, $actor->id);
                $deleted[] = $expense->id;
            }

            return [
                'deleted' => $deleted,
                'skipped' => $requestedIds->diff($deleted)->values()->all(),
            ];
        });
    }

    /**
     * Import expenses from an uploaded file.
     *
     * @return array{imported: int, skipped: array<int, array{row: int, reason: string}>}
     */
    public function import(ImportExpenseRequest $request): array
    {
        return $this->importer->import(
            $request->file('file'),
            $request->user()->id
        );
    }

    /**
     * Export expenses matching the given filters as a CSV download.
     *
     * @param  array<string, mixed>  $filters
     */
    public function export(
        array $filters,
        User $actor
    ): StreamedResponse {
        return $this->exporter->export($filters, $actor);
    }

    /**
     * Expose the importer service for controller-level preview/commit actions.
     */
    public function importer(): ImporterService
    {
        return $this->importer;
    }
}
