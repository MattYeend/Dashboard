<?php

declare(strict_types=1);

namespace App\Services\ExpenseStatuses;

use App\Actions\DeleteResource;
use App\Models\ExpenseStatus;
use App\Models\Log;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class DeleterService
{
    /**
     * Inject the required services into the deleter service.
     */
    public function __construct(
        protected readonly AuditLogService $auditLogService,
        protected readonly ActiveCheckerService $activeChecker,
        protected readonly DeleteResource $deleteResource,
    ) {}

    /**
     * Soft delete an expense status.
     *
     * @throws AuthorizationException
     * @throws \Exception
     */
    public function delete(
        ExpenseStatus $expenseStatus,
        int $deletedBy,
        ?User $actor = null
    ): bool {
        if (! $this->activeChecker->canBeDeleted($expenseStatus)) {
            throw new AuthorizationException('System statuses cannot be deleted.');
        }

        $actor ??= User::findOrFail($deletedBy);

        return $this->deleteResource->handle(
            $expenseStatus,
            function (ExpenseStatus $expenseStatus) use ($actor, $deletedBy): void {
                $expenseStatus->deleted_by = $deletedBy;
                $expenseStatus->deleted_at = now();
                $expenseStatus->save();

                $this->auditLogService->record(
                    Log::ACTION_DELETE_EXPENSE_STATUS,
                    $actor,
                    $expenseStatus,
                    ['before' => $this->auditLogService->snapshot($expenseStatus)],
                );
            });
    }

    /**
     * Force delete an expense status (permanent deletion).
     *
     * Only a trashed status can reach this, and a system status can never
     * be trashed, so no system guard is needed here.
     *
     * @throws \Exception
     */
    public function forceDelete(
        ExpenseStatus $expenseStatus,
        int $deletedBy
    ): bool {
        $actor = User::findOrFail($deletedBy);

        return $this->deleteResource->forceHandle(
            $expenseStatus,
            function (ExpenseStatus $expenseStatus) use ($actor): void {
                $this->auditLogService->record(
                    Log::ACTION_FORCE_DELETE_EXPENSE_STATUS,
                    $actor,
                    $expenseStatus,
                    ['before' => $this->auditLogService->snapshot($expenseStatus)],
                );
            });
    }

    /**
     * Delete multiple expense statuses.
     *
     * Each status is routed through delete(), so the system status guard
     * applies to every item.
     *
     * @param  array<int, int>  $expenseStatusIds
     *
     * @throws \Exception
     */
    public function deleteMultiple(
        array $expenseStatusIds,
        int $deletedBy
    ): int {
        $count = 0;

        DB::transaction(function () use ($expenseStatusIds, $deletedBy, &$count) {
            $actor = User::findOrFail($deletedBy);
            $expenseStatuses = ExpenseStatus::whereIn('id', $expenseStatusIds)->get();

            foreach ($expenseStatuses as $expenseStatus) {
                if ($this->delete($expenseStatus, $deletedBy, $actor)) {
                    $count++;
                }
            }
        });

        return $count;
    }
}
