<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Actions\CreateResource;
use App\Models\Contract;
use App\Models\Log;
use App\Models\User;
use App\Services\AuditLogService;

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
     * Create a new contract.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(
        array $data,
        int $createdBy
    ): Contract {
        $actor = User::findOrFail($createdBy);

        return $this->createResource->handle(
            $data,
            function (array $data) use ($actor): Contract {
                $contract = $this->persist($data, $actor->id);

                $this->auditLogService->record(
                    Log::ACTION_CREATE_CONTRACT,
                    $actor,
                    $contract,
                    ['after' => $this->auditLogService->snapshot($contract)],
                );

                return $contract;
            });
    }

    /**
     * Save a new contract without an audit entry, so the importer can write
     * one summary entry for a whole batch.
     *
     * @param  array<string, mixed>  $data
     */
    public function persist(
        array $data,
        int $actorId
    ): Contract {
        $contract = new Contract;

        // status_id is not mass assignable, so forceFill the prepared data.
        $contract->forceFill([
            ...$this->dataPreparation->prepareForCreation($data),
            'created_by' => $actorId,
        ])->save();

        return $contract;
    }
}
