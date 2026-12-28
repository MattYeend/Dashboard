<?php

declare(strict_types=1);

namespace App\Services\ExpenseStatuses;

use App\Actions\CreateResource;
use App\Models\ExpenseStatus;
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
     * Create a new expense status.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ModelNotFoundException
     */
    public function create(
        array $data,
        int $createdBy
    ): ExpenseStatus {
        $actor = User::findOrFail($createdBy);

        return $this->createResource->handle(
            $data,
            function (array $data) use ($createdBy, $actor): ExpenseStatus {
                $expenseStatusData = $this->dataPreparation->prepareForCreation($data);

                $newExpenseStatus = ExpenseStatus::create($expenseStatusData);

                $newExpenseStatus->forceFill([
                    'created_by' => $createdBy,
                ])->save();

                $this->auditLogService->record(
                    Log::ACTION_CREATE_EXPENSE_STATUS,
                    $actor,
                    $newExpenseStatus,
                    ['after' => $this->auditLogService->snapshot($newExpenseStatus)],
                );

                return $newExpenseStatus;
            });
    }
}
