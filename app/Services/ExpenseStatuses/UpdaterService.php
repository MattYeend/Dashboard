<?php

declare(strict_types=1);

namespace App\Services\ExpenseStatuses;

use App\Actions\UpdateResource;
use App\Models\ExpenseStatus;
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
     * Update an existing expense status.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws \Exception
     */
    public function update(
        ExpenseStatus $expenseStatus,
        array $data,
        int $updatedBy
    ): ExpenseStatus {
        $actor = User::findOrFail($updatedBy);

        $before = $this->auditLogService->snapshot($expenseStatus);

        $expenseStatusData = $this->dataPreparation->prepareForUpdate($data, $expenseStatus);

        return $this->updateResource->handle(
            $expenseStatus,
            $expenseStatusData,
            function (ExpenseStatus $expenseStatus) use ($actor, $before, $updatedBy): void {
                $expenseStatus->forceFill([
                    'updated_by' => $updatedBy,
                ])->save();

                $fresh = $expenseStatus->fresh();

                $this->auditLogService->record(
                    Log::ACTION_UPDATE_EXPENSE_STATUS,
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
