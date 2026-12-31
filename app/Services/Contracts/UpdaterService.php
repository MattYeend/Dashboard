<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Actions\UpdateResource;
use App\Models\Contract;
use App\Models\Log;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class UpdaterService
{
    /**
     * Inject the required services into the updater service.
     */
    public function __construct(
        protected readonly DataPreparationService $dataPreparation,
        protected readonly ActiveCheckerService $activeChecker,
        protected readonly AuditLogService $auditLogService,
        protected readonly UpdateResource $updateResource,
    ) {}

    /**
     * Update an existing contract.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     */
    public function update(
        Contract $contract,
        array $data,
        int $updatedBy
    ): Contract {
        // Locked so that an edit cannot race a status change. Super Admin
        // bypasses the policy through Gate::before, so check again here.
        return DB::transaction(function () use ($contract, $data, $updatedBy): Contract {
            $locked = Contract::query()
                ->whereKey($contract->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $this->activeChecker->isEditable($locked)) {
                throw new AuthorizationException('Only draft or active contracts can be edited.');
            }

            $actor = User::findOrFail($updatedBy);
            $before = $this->auditLogService->snapshot($locked);

            $locked->forceFill(['updated_by' => $updatedBy]);

            return $this->updateResource->handle(
                $locked,
                $this->dataPreparation->prepareForUpdate($data),
                function (Contract $contract) use ($actor, $before): void {
                    $fresh = $contract->fresh();

                    $this->auditLogService->record(
                        Log::ACTION_UPDATE_CONTRACT,
                        $actor,
                        $fresh,
                        [
                            'before' => $before,
                            'after' => $this->auditLogService->snapshot($fresh),
                        ],
                    );
                });
        });
    }
}
