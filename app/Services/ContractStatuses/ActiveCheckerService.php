<?php

declare(strict_types=1);

namespace App\Services\ContractStatuses;

use App\Models\ContractStatus;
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
     * Check if contract status is active (not soft-deleted).
     */
    public function isActive(ContractStatus $contractStatus): bool
    {
        return ! $contractStatus->trashed();
    }

    /**
     * Check if contract status is soft-deleted.
     */
    public function isTrashed(ContractStatus $contractStatus): bool
    {
        return $contractStatus->trashed();
    }

    /**
     * Check if contract status is active (not soft-deleted) and can be
     * updated/deleted.
     */
    public function canBeModified(ContractStatus $contractStatus): bool
    {
        return $this->isActive($contractStatus);
    }

    /**
     * Check if the status is a protected system status.
     */
    public function isSystem(ContractStatus $contractStatus): bool
    {
        return $contractStatus->isSystem();
    }

    /**
     * Check if the status can be deleted: active and not a system status.
     */
    public function canBeDeleted(ContractStatus $contractStatus): bool
    {
        return $this->canBeModified($contractStatus)
            && ! $this->isSystem($contractStatus);
    }

    /**
     * Check if contract status is soft-deleted and can be restored/force-deleted.
     */
    public function canBeRestoredOrForceDeleted(ContractStatus $contractStatus): bool
    {
        return $this->isTrashed($contractStatus);
    }

    /**
     * Check if user can modify contract status (update/delete) or
     * restore/force-delete contract status based on its active status.
     */
    public function canUserPerformAction(
        User $actor,
        string $action,
        ContractStatus $target,
    ): bool {
        return match ($action) {
            'modify' => $this->roleChecker->isAdmin($actor) && $this->canBeModified($target),
            'delete' => $this->roleChecker->isAdmin($actor) && $this->canBeDeleted($target),
            'restoreOrForceDelete' => $this->roleChecker->isAdmin($actor) && $this->canBeRestoredOrForceDeleted($target),
            default => false,
        };
    }
}
