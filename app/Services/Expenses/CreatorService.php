<?php

declare(strict_types=1);

namespace App\Services\Expenses;

use App\Actions\CreateResource;
use App\Models\Expense;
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
     * Create a new expense. The claimant is always the acting user.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(
        array $data,
        int $createdBy
    ): Expense {
        $actor = User::findOrFail($createdBy);

        return $this->createResource->handle(
            $data,
            function (array $data) use ($actor): Expense {
                $expense = $this->persist($data, $actor->id);

                $this->auditLogService->record(
                    Log::ACTION_CREATE_EXPENSE,
                    $actor,
                    $expense,
                    ['after' => $this->auditLogService->snapshot($expense)],
                );

                return $expense;
            });
    }

    /**
     * Save a new expense without an audit entry, so the importer can write one
     * summary entry for a whole batch.
     *
     * @param  array<string, mixed>  $data
     */
    public function persist(
        array $data,
        int $actorId
    ): Expense {
        $expense = new Expense;

        $expense->forceFill([
            ...$this->dataPreparation->prepareForCreation($data),
            'user_id' => $actorId,
            'created_by' => $actorId,
        ])->save();

        return $expense;
    }
}
