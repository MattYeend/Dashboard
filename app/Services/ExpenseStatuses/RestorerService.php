<?php

declare(strict_types=1);

namespace App\Services\ExpenseStatuses;

use App\Actions\RestoreResource;
use App\Models\ExpenseStatus;
use App\Models\Log;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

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
     * Restore a soft-deleted expense status.
     *
     * @throws \Exception
     */
    public function restore(
        ExpenseStatus $expenseStatus,
        int $restoredBy,
        ?User $actor = null
    ): ExpenseStatus {
        $actor ??= User::findOrFail($restoredBy);

        return $this->restoreResource->handle(
            $expenseStatus,
            function (ExpenseStatus $expenseStatus) use ($actor, $restoredBy): void {
                $expenseStatus->restored_by = $restoredBy;
                $expenseStatus->restored_at = now();
                $expenseStatus->save();

                $this->auditLogService->record(
                    Log::ACTION_RESTORE_EXPENSE_STATUS,
                    $actor,
                    $expenseStatus,
                    ['before' => $this->auditLogService->snapshot($expenseStatus)],
                );
            });
    }

    /**
     * Restore multiple soft-deleted expense statuses.
     *
     * @param  array<int, int>  $expenseStatusIds
     * @return int Number of expense statuses restored
     *
     * @throws \Exception
     */
    public function restoreMultiple(
        array $expenseStatusIds,
        int $restoredBy
    ): int {
        $count = 0;

        DB::transaction(function () use ($expenseStatusIds, $restoredBy, &$count) {
            $actor = User::findOrFail($restoredBy);

            /** @var Collection<int,ExpenseStatus> $expenseStatuses */
            $expenseStatuses = ExpenseStatus::withTrashed()
                ->whereIn('id', $expenseStatusIds)
                ->get();

            foreach ($expenseStatuses as $expenseStatus) {
                if ($expenseStatus->trashed()) {
                    $this->restore($expenseStatus, $restoredBy, $actor);
                    $count++;
                }
            }
        });

        return $count;
    }
}
