<?php

declare(strict_types=1);

namespace App\Services\ContractStatuses;

use App\Http\Requests\ContractStatuses\ImportContractStatusRequest;
use App\Http\Requests\ContractStatuses\StoreContractStatusRequest;
use App\Http\Requests\ContractStatuses\UpdateContractStatusRequest;
use App\Models\ContractStatus;
use App\Models\User;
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
    ) {}

    /**
     * Create a new contract status.
     */
    public function store(StoreContractStatusRequest $request): ContractStatus
    {
        return $this->creator->create(
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Update an existing contract status.
     */
    public function update(
        UpdateContractStatusRequest $request,
        ContractStatus $contractStatus
    ): ContractStatus {
        return $this->updater->update(
            $contractStatus,
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Soft delete a contract status.
     */
    public function destroy(
        ContractStatus $contractStatus,
        User $actor
    ): void {
        $this->destructor->delete($contractStatus, $actor->id);
    }

    /**
     * Restore a soft-deleted contract status.
     */
    public function restore(
        int $id,
        User $actor
    ): ContractStatus {
        $contractStatus = ContractStatus::onlyTrashed()->findOrFail($id);

        return $this->restorer->restore($contractStatus, $actor->id);
    }

    /**
     * Force delete a contract status, permanently removing it from the database.
     */
    public function forceDelete(
        int $id,
        User $actor
    ): void {
        $contractStatus = ContractStatus::onlyTrashed()->findOrFail($id);

        $this->destructor->forceDelete($contractStatus, $actor->id);
    }

    /**
     * Bulk restore contract statuses.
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

            $contractStatuses = ContractStatus::onlyTrashed()
                ->whereIn('id', $requestedIds)
                ->orderBy('id')
                ->get();

            $restored = [];

            foreach ($contractStatuses as $contractStatus) {
                /** @var ContractStatus $contractStatus */
                $authoriseCallback($contractStatus);
                $this->restorer->restore($contractStatus, $actor->id);
                $restored[] = $contractStatus->id;
            }

            return [
                'restored' => $restored,
                'skipped' => $requestedIds->diff($restored)->values()->all(),
            ];
        });
    }

    /**
     * Bulk soft delete contract statuses. Missing and system statuses are
     * skipped, so one protected row cannot leave the batch half finished.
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

            $contractStatuses = ContractStatus::query()
                ->whereIn('id', $requestedIds)
                ->orderBy('id')
                ->get()
                ->reject(fn (ContractStatus $contractStatus): bool => $contractStatus->isSystem());

            $deleted = [];

            foreach ($contractStatuses as $contractStatus) {
                /** @var ContractStatus $contractStatus */
                $authoriseCallback($contractStatus);
                $this->destructor->delete($contractStatus, $actor->id);
                $deleted[] = $contractStatus->id;
            }

            return [
                'deleted' => $deleted,
                'skipped' => $requestedIds->diff($deleted)->values()->all(),
            ];
        });
    }

    /**
     * Import contract statuses from an uploaded file.
     *
     * @return array{imported: int, skipped: array<int, array{row: int, reason: string}>}
     */
    public function import(ImportContractStatusRequest $request): array
    {
        return $this->importer->import(
            $request->file('file'),
            $request->user()->id
        );
    }

    /**
     * Export contract statuses matching the given filters as a CSV download.
     *
     * @param  array<string, mixed>  $filters
     */
    public function export(array $filters, User $actor): StreamedResponse
    {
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
