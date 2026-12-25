<?php

declare(strict_types=1);

namespace App\Services\Expenses;

use App\Actions\RestoreResource;
use App\Models\Expense;
use App\Models\Log;
use App\Models\User;
use App\Services\AuditLogService;

class RestorerService
{
    /**
     * Inject the required services into the restorer service.
     */
    public function __construct(
        protected readonly AuditLogService $auditLogService,
        protected readonly RestoreResource $restoreResource,
    ) {}

    /**
     * Restore a soft-deleted expense.
     *
     * @throws \Exception
     */
    public function restore(
        Expense $expense,
        int $restoredBy,
        ?User $actor = null
    ): Expense {
        $actor ??= User::findOrFail($restoredBy);

        return $this->restoreResource->handle(
            $expense,
            function (Expense $expense) use ($actor, $restoredBy): void {
                $expense->restored_by = $restoredBy;
                $expense->restored_at = now();
                $expense->save();

                $this->auditLogService->record(
                    Log::ACTION_RESTORE_EXPENSE,
                    $actor,
                    $expense,
                    ['before' => $this->auditLogService->snapshot($expense)],
                );
            });
    }
}
