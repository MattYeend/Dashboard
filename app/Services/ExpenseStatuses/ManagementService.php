<?php

declare(strict_types=1);

namespace App\Services\ExpenseStatuses;

use App\Http\Requests\ExpenseStatuses\ImportExpenseStatusRequest;
use App\Http\Requests\ExpenseStatuses\StoreExpenseStatusRequest;
use App\Http\Requests\ExpenseStatuses\UpdateExpenseStatusRequest;
use App\Models\ExpenseStatus;
use App\Models\User;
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
    ) {}

    /**
     * Create a new expense status.
     */
    public function store(StoreExpenseStatusRequest $request): ExpenseStatus
    {
        return $this->creator->create(
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Update an existing expense status.
     */
    public function update(
        UpdateExpenseStatusRequest $request,
        ExpenseStatus $expenseStatus
    ): ExpenseStatus {
        return $this->updater->update(
            $expenseStatus,
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Soft delete an expense status.
     */
    public function destroy(
        ExpenseStatus $expenseStatus,
        User $actor
    ): void {
        $this->destructor->delete($expenseStatus, $actor->id);
    }

    /**
     * Restore a soft-deleted expense status.
     */
    public function restore(
        int $id,
        User $actor
    ): ExpenseStatus {
        $expenseStatus = ExpenseStatus::onlyTrashed()->findOrFail($id);

        return $this->restorer->restore($expenseStatus, $actor->id);
    }

    /**
     * Force delete an expense status, permanently removing it from the database.
     */
    public function forceDelete(
        int $id,
        User $actor
    ): void {
        $expenseStatus = ExpenseStatus::onlyTrashed()->findOrFail($id);

        $this->destructor->forceDelete($expenseStatus, $actor->id);
    }

    /**
     * Bulk restore expense statuses.
     *
     * @param  array<int, int>  $ids
     * @return array{restored: array<int, int>, skipped: array<int, int>}
     */
    public function bulkRestore(
        array $ids,
        User $actor,
        callable $authoriseCallback
    ): array {
        $requestedIds = collect($ids)->unique()->values();

        $expenseStatusesById = ExpenseStatus::onlyTrashed()
            ->whereIn('id', $requestedIds)
            ->get()
            ->keyBy('id');

        $restored = [];
        $skipped = [];

        foreach ($requestedIds as $id) {
            $expenseStatus = $expenseStatusesById->get($id);

            if ($expenseStatus === null) {
                $skipped[] = $id;

                continue;
            }

            $authoriseCallback($expenseStatus);

            $this->restorer->restore($expenseStatus, $actor->id);

            $restored[] = $expenseStatus->id;
        }

        return [
            'restored' => $restored,
            'skipped' => $skipped,
        ];
    }

    /**
     * Bulk soft delete expense statuses. Missing and system statuses are
     * skipped, so one protected row cannot leave the batch half finished.
     *
     * @param  array<int, int>  $ids
     * @return array{deleted: array<int, int>, skipped: array<int, int>}
     */
    public function bulkDelete(
        array $ids,
        User $actor,
        callable $authoriseCallback
    ): array {
        $requestedIds = collect($ids)->unique()->values();

        $expenseStatusesById = ExpenseStatus::whereIn('id', $requestedIds)->get()->keyBy('id');

        $deleted = [];
        $skipped = [];

        foreach ($requestedIds as $id) {
            $expenseStatus = $expenseStatusesById->get($id);

            if ($expenseStatus === null || $expenseStatus->isSystem()) {
                $skipped[] = $id;

                continue;
            }

            $authoriseCallback($expenseStatus);

            $this->destructor->delete($expenseStatus, $actor->id);

            $deleted[] = $expenseStatus->id;
        }

        return [
            'deleted' => $deleted,
            'skipped' => $skipped,
        ];
    }

    /**
     * Import expense statuses from an uploaded file.
     *
     * @return array{imported: int, skipped: array<int, array{row: int, reason: string}>}
     */
    public function import(ImportExpenseStatusRequest $request): array
    {
        return $this->importer->import(
            $request->file('file'),
            $request->user()->id
        );
    }

    /**
     * Export expense statuses matching the given filters as a CSV download.
     *
     * @param  array<string, mixed>  $filters
     */
    public function export(array $filters): StreamedResponse
    {
        return $this->exporter->export($filters);
    }

    /**
     * Expose the importer service for controller-level preview/commit actions.
     */
    public function importer(): ImporterService
    {
        return $this->importer;
    }
}
