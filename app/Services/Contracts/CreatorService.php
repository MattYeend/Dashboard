<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Actions\CreateResource;
use App\Models\Contract;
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
     * Create a new contract.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ModelNotFoundException
     */
    public function create(
        array $data,
        int $createdBy
    ): Contract {
        $actor = User::findOrFail($createdBy);

        return $this->createResource->handle(
            $data,
            function (array $data) use ($createdBy, $actor): Contract {
                $contractData = $this->dataPreparation->prepareForCreation(
                    $data,
                );

                $newContract = Contract::create($contractData);

                $newContract->forceFill([
                    'created_by' => $createdBy,
                ])->save();

                $this->auditLogService->record(
                    Log::ACTION_CREATE_CONTRACT,
                    $actor,
                    $newContract,
                    [
                        'after' => $this->auditLogService->snapshot(
                            $newContract,
                        ),
                    ],
                );

                return $newContract;
            },
        );
    }
}
