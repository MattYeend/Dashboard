<?php

declare(strict_types=1);

namespace App\Services\ExpenseStatuses;

use App\Models\ExpenseStatus;
use App\Models\User;
use App\Services\UserRoleCheckerService;

class ActiveCheckerService
{
    /**
     * Inject the required services into the active checker service.
     */
    public function __construct(
        protected readonly UserRoleCheckerService $roleChecker
    ) {}

    /**
     * Check if expense status is active (not soft-deleted).
     */
    public function isActive(
        ExpenseStatus $expenseStatus
    ): bool {
        return ! $expenseStatus->trashed();
    }

    /**
     * Check if expense status is soft-deleted.
     */
    public function isTrashed(
        ExpenseStatus $expenseStatus
    ): bool {
        return $expenseStatus->trashed();
    }

    /**
     * Check if expense status is active (not soft-deleted) and can be
     * updated/deleted.
     */
    public function canBeModified(
        ExpenseStatus $expenseStatus
    ): bool {
        return $this->isActive($expenseStatus);
    }

    /**
     * Check if the status is a protected system status.
     */
    public function isSystem(
        ExpenseStatus $expenseStatus
    ): bool {
        return $expenseStatus->isSystem();
    }

    /**
     * Check if the status can be deleted: active and not a system status.
     */
    public function canBeDeleted(
        ExpenseStatus $expenseStatus
    ): bool {
        return $this->canBeModified(
            $expenseStatus) &&
            ! $this->isSystem($expenseStatus);
    }

    /**
     * Check if expense status is soft-deleted and can be restored/force-deleted.
     */
    public function canBeRestoredOrForceDeleted(
        ExpenseStatus $expenseStatus
    ): bool {
        return $this->isTrashed($expenseStatus);
    }

    /**
     * Check if user can modify expense status (update/delete) or
     * restore/force-delete expense status based on its active status.
     */
    public function canUserPerformAction(
        User $actor,
        string $action,
        ExpenseStatus $target,
    ): bool {
        return match ($action) {
            'modify' => $this->roleChecker->isAdmin($actor) && $this->canBeModified($target),
            'delete' => $this->roleChecker->isAdmin($actor) && $this->canBeDeleted($target),
            'restoreOrForceDelete' => $this->roleChecker->isAdmin($actor) && $this->canBeRestoredOrForceDeleted($target),
            default => false,
        };
    }
}
