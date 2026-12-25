<?php

declare(strict_types=1);

namespace App\Services\Expenses;

use App\Actions\DeleteResource;
use App\Models\Expense;
use App\Models\Log;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Auth\Access\AuthorizationException;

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
     * Soft delete an expense.
     *
     * @throws AuthorizationException
     * @throws \Exception
     */
    public function delete(
        Expense $expense,
        int $deletedBy,
        ?User $actor = null
    ): bool {
        if (! $this->activeChecker->canBeDeleted($expense)) {
            throw new AuthorizationException('Only draft or rejected expenses can be deleted.');
        }

        $actor ??= User::findOrFail($deletedBy);

        return $this->deleteResource->handle(
            $expense,
            function (Expense $expense) use ($actor, $deletedBy): void {
                $expense->deleted_by = $deletedBy;
                $expense->deleted_at = now();
                $expense->save();

                $this->auditLogService->record(
                    Log::ACTION_DELETE_EXPENSE,
                    $actor,
                    $expense,
                    ['before' => $this->auditLogService->snapshot($expense)],
                );
            });
    }

    /**
     * Force delete an expense (permanent deletion).
     *
     * @throws \Exception
     */
    public function forceDelete(
        Expense $expense,
        int $deletedBy
    ): bool {
        $actor = User::findOrFail($deletedBy);

        return $this->deleteResource->forceHandle(
            $expense,
            function (Expense $expense) use ($actor): void {
                $this->auditLogService->record(
                    Log::ACTION_FORCE_DELETE_EXPENSE,
                    $actor,
                    $expense,
                    ['before' => $this->auditLogService->snapshot($expense)],
                );
            });
    }
}
