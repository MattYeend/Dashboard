<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrderStatuses;

use App\Models\PurchaseOrderStatus;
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
     * Check if purchase order status is active (not soft-deleted).
     */
    public function isActive(
        PurchaseOrderStatus $purchaseOrderStatus
        ): bool
    {
        return ! $purchaseOrderStatus->trashed();
    }

    /**
     * Check if purchase order status is soft-deleted.
     */
    public function isTrashed(
        PurchaseOrderStatus $purchaseOrderStatus
        ): bool
    {
        return $purchaseOrderStatus->trashed();
    }

    /**
     * Check if purchase order status is active (not soft-deleted) and can be
     * updated/deleted.
     */
    public function canBeModified(
        PurchaseOrderStatus $purchaseOrderStatus
        ): bool
    {
        return $this->isActive($purchaseOrderStatus);
    }

    /**
     * Check if the status is a protected system status.
     */
    public function isSystem(
        PurchaseOrderStatus $purchaseOrderStatus
        ): bool
    {
        return $purchaseOrderStatus->isSystem();
    }

    /**
     * Check if the status can be deleted: active and not a system status.
     */
    public function canBeDeleted(
        PurchaseOrderStatus $purchaseOrderStatus
        ): bool
    {
        return $this->canBeModified(
            $purchaseOrderStatus) && 
            ! $this->isSystem($purchaseOrderStatus);
    }

    /**
     * Check if purchase order status is soft-deleted and can be restored/force-deleted.
     */
    public function canBeRestoredOrForceDeleted(
        PurchaseOrderStatus $purchaseOrderStatus
    ): bool {
        return $this->isTrashed($purchaseOrderStatus);
    }

    /**
     * Check if user can modify purchase order status (update/delete) or
     * restore/force-delete purchase order status based on its active status.
     */
    public function canUserPerformAction(
        User $actor,
        string $action,
        PurchaseOrderStatus $target,
    ): bool {
        return match ($action) {
            'modify' => $this->roleChecker->isAdmin($actor) && $this->canBeModified($target),
            'delete' => $this->roleChecker->isAdmin($actor) && $this->canBeDeleted($target),
            'restoreOrForceDelete' => $this->roleChecker->isAdmin($actor) && $this->canBeRestoredOrForceDeleted($target),
            default => false,
        };
    }
}