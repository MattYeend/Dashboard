<?php

declare(strict_types=1);

namespace App\Services\ContractStatuses;

use App\Actions\CreateResource;
use App\Models\ContractStatus;
use App\Models\Log;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class CreatorService
{
    /**
     * Inject the required services into the creator service.
     */
    public function __construct(
        protected readonly DataPreparationService $dataPreparation,
        protected readonly AuditLogService $auditLogService,
        protected readonly CreateResource $createResource,
    ) {}

    /**
     * Create a new contract status.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ModelNotFoundException
     */
    public function create(
        array $data,
        int $createdBy
    ): ContractStatus {
        $actor = User::findOrFail($createdBy);

        return $this->createResource->handle(
            $data,
            function (array $data) use ($createdBy, $actor): ContractStatus {
                $contractStatusData = $this->dataPreparation->prepareForCreation($data);

                $newContractStatus = new ContractStatus;

                $newContractStatus->forceFill([
                    ...$contractStatusData,
                    'created_by' => $createdBy,
                ])->save();

                $this->auditLogService->record(
                    Log::ACTION_CREATE_CONTRACT_STATUS,
                    $actor,
                    $newContractStatus,
                    ['after' => $this->auditLogService->snapshot($newContractStatus)],
                );

                return $newContractStatus;
            });
    }
}
