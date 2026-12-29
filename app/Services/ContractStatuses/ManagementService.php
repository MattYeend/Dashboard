<?php

declare(strict_types=1);

namespace App\Services\ContractStatuses;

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
     * @param  array<int, int>  $ids
     * @return array{restored: array<int, int>, skipped: array<int, int>}
     */
    public function bulkRestore(
        array $ids,
        User $actor,
        callable $authoriseCallback
    ): array {
        // All or nothing: a failed authorisation rolls the batch back.
        return DB::transaction(function () use ($ids, $actor, $authoriseCallback): array {
            $requestedIds = collect($ids)->unique()->values();

            $contractStatusesById = ContractStatus::onlyTrashed()
                ->whereIn('id', $requestedIds)
                ->get()
                ->keyBy('id');

            $restored = [];
            $skipped = [];

            foreach ($requestedIds as $id) {
                $contractStatus = $contractStatusesById->get($id);

                if ($contractStatus === null) {
                    $skipped[] = $id;

                    continue;
                }

                $authoriseCallback($contractStatus);

                $this->restorer->restore($contractStatus, $actor->id);

                $restored[] = $contractStatus->id;
            }

            return [
                'restored' => $restored,
                'skipped' => $skipped,
            ];
        });
    }

    /**
     * Bulk soft delete contract statuses. Missing and system statuses are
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
        // All or nothing: a failed authorisation rolls the batch back.
        return DB::transaction(function () use ($ids, $actor, $authoriseCallback): array {
            $requestedIds = collect($ids)->unique()->values();

            $contractStatusesById = ContractStatus::whereIn('id', $requestedIds)->get()->keyBy('id');

            $deleted = [];
            $skipped = [];

            foreach ($requestedIds as $id) {
                $contractStatus = $contractStatusesById->get($id);

                if ($contractStatus === null || $contractStatus->isSystem()) {
                    $skipped[] = $id;

                    continue;
                }

                $authoriseCallback($contractStatus);

                $this->destructor->delete($contractStatus, $actor->id);

                $deleted[] = $contractStatus->id;
            }

            return [
                'deleted' => $deleted,
                'skipped' => $skipped,
            ];
        });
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
