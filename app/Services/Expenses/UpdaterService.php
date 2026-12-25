<?php

declare(strict_types=1);

namespace App\Services\Expenses;

use App\Actions\UpdateResource;
use App\Models\Expense;
use App\Models\Log;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Auth\Access\AuthorizationException;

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
     * Update an existing expense.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     */
    public function update(Expense $expense, array $data, int $updatedBy): Expense
    {
        // Second layer: Super Admin bypasses the policy through Gate::before.
        if (! $this->activeChecker->isEditable($expense)) {
            throw new AuthorizationException('Only draft or rejected expenses can be edited.');
        }

        $actor = User::findOrFail($updatedBy);
        $before = $this->auditLogService->snapshot($expense);
        $payload = $this->dataPreparation->prepareForUpdate($data, $expense);

        // total_amount is not mass assignable, so set it separately.
        $expense->forceFill([
            'total_amount' => $payload['total_amount'],
            'updated_by' => $updatedBy,
        ]);
        unset($payload['total_amount']);

        return $this->updateResource->handle(
            $expense,
            $payload,
            function (Expense $expense) use ($actor, $before): void {
                $fresh = $expense->fresh();

                $this->auditLogService->record(
                    Log::ACTION_UPDATE_EXPENSE,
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
