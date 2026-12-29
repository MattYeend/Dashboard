<?php

declare(strict_types=1);

namespace App\Services\ContractStatuses;

use App\Actions\UpdateResource;
use App\Models\ContractStatus;
use App\Models\Log;
use App\Models\User;
use App\Services\AuditLogService;

class UpdaterService
{
    /**
     * Inject the required services into the updater service.
     */
    public function __construct(
        protected readonly DataPreparationService $dataPreparation,
        protected readonly AuditLogService $auditLogService,
        protected readonly UpdateResource $updateResource,
    ) {}

    /**
     * Update an existing contract status.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws \Exception
     */
    public function update(
        ContractStatus $contractStatus,
        array $data,
        int $updatedBy
    ): ContractStatus {
        $actor = User::findOrFail($updatedBy);

        $before = $this->auditLogService->snapshot($contractStatus);

        $contractStatusData = $this->dataPreparation->prepareForUpdate($data, $contractStatus);

        $contractStatus->forceFill(['updated_by' => $updatedBy]);

        return $this->updateResource->handle(
            $contractStatus,
            $contractStatusData,
            function (ContractStatus $contractStatus) use ($actor, $before): void {
                $fresh = $contractStatus->fresh();

                $this->auditLogService->record(
                    Log::ACTION_UPDATE_CONTRACT_STATUS,
                    $actor,
                    $fresh,
                    [
                        'before' => $before,
                        'after' => $this->auditLogService->snapshot($fresh),
                    ],
                );
            });
    }
}
