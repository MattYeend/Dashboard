<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Http\Requests\Contracts\ImportContractRequest;
use App\Http\Requests\Contracts\StoreContractRequest;
use App\Http\Requests\Contracts\UpdateContractRequest;
use App\Models\Contract;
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
     * Create a new contract.
     */
    public function store(StoreContractRequest $request): Contract
    {
        return $this->creator->create(
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Refuse the edit form for a contract that is no longer editable.
     *
     * A Super Admin gate bypass skips the policy, so the workflow rule is
     * enforced here as well.
     *
     * @throws AuthorizationException
     */
    public function assertEditable(Contract $contract): void
    {
        if (! $this->activeChecker->isEditable($contract)) {
            throw new AuthorizationException('Only draft or active contracts can be edited.');
        }
    }

    /**
     * Update an existing contract.
     */
    public function update(
        UpdateContractRequest $request,
        Contract $contract
    ): Contract {
        return $this->updater->update(
            $contract,
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Soft delete a contract.
     */
    public function destroy(
        Contract $contract,
        User $actor
    ): void {
        $this->destructor->delete($contract, $actor->id);
    }

    /**
     * Restore a soft-deleted contract.
     */
    public function restore(
        int $id,
        User $actor
    ): Contract {
        $contract = Contract::onlyTrashed()->findOrFail($id);

        return $this->restorer->restore($contract, $actor->id);
    }

    /**
     * Force delete a contract, permanently removing it from the database.
     */
    public function forceDelete(
        int $id,
        User $actor
    ): void {
        $contract = Contract::onlyTrashed()->findOrFail($id);

        $this->destructor->forceDelete($contract, $actor->id);
    }

    /**
     * Bulk restore contracts.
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

            $contracts = Contract::onlyTrashed()
                ->whereIn('id', $requestedIds)
                ->orderBy('id')
                ->get();

            $restored = [];

            foreach ($contracts as $contract) {
                /** @var Contract $contract */
                $authoriseCallback($contract);
                $this->restorer->restore($contract, $actor->id);
                $restored[] = $contract->id;
            }

            return [
                'restored' => $restored,
                'skipped' => $requestedIds->diff($restored)->values()->all(),
            ];
        });
    }

    /**
     * Bulk soft delete contracts.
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

            $contracts = Contract::query()
                ->whereIn('id', $requestedIds)
                ->orderBy('id')
                ->get();

            $deleted = [];

            foreach ($contracts as $contract) {
                /** @var Contract $contract */
                $authoriseCallback($contract);
                $this->destructor->delete($contract, $actor->id);
                $deleted[] = $contract->id;
            }

            return [
                'deleted' => $deleted,
                'skipped' => $requestedIds->diff($deleted)->values()->all(),
            ];
        });
    }

    /**
     * Import contracts from an uploaded file.
     *
     * @return array{imported: int, skipped: array<int, array{row: int, reason: string}>}
     */
    public function import(ImportContractRequest $request): array
    {
        return $this->importer->import(
            $request->file('file'),
            $request->user()->id
        );
    }

    /**
     * Export contracts matching the given filters as a CSV download.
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
