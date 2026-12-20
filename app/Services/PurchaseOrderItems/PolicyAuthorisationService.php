<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrderItems;

use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Services\Concerns\ChecksOrganisationBoundary;
use App\Services\UserRoleCheckerService;

class PolicyAuthorisationService
{
    use ChecksOrganisationBoundary;

    /**
     * Inject the required services into the policy authorisation service.
     */
    public function __construct(
        protected readonly ActiveCheckerService $activeChecker,
        protected readonly UserRoleCheckerService $roleChecker
    ) {}

    /**
     * Check if user is admin or super admin.
     */
    public function isAdmin(User $user): bool
    {
        return $this->roleChecker->isAdmin($user);
    }

    /**
     * Check if the purchase order item is active (not soft-deleted).
     */
    public function isActive(PurchaseOrderItem $purchaseOrderItem): bool
    {
        return $this->activeChecker->isActive($purchaseOrderItem);
    }

    /**
     * Check if the purchase order item is soft-deleted.
     */
    public function isTrashed(PurchaseOrderItem $purchaseOrderItem): bool
    {
        return $this->activeChecker->isTrashed($purchaseOrderItem);
    }

    /**
     * Determine whether the user can view the purchase order item list.
     */
    public function canViewAny(User $actor): bool
    {
        return $actor->can('view any purchase order item');
    }

    /**
     * Determine whether the user can create purchase order items.
     */
    public function canCreate(User $actor): bool
    {
        return $actor->can('create purchase order item');
    }

    /**
     * Determine whether the user can view the purchase order item.
     */
    public function canView(User $actor, PurchaseOrderItem $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('view purchase order item')
            && $this->activeChecker->isActive($target);
    }

    /**
     * Determine whether the user can update the purchase order item.
     */
    public function canUpdate(User $actor, PurchaseOrderItem $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('edit purchase order item')
            && $this->activeChecker->canBeModified($target);
    }

    /**
     * Determine whether the user can delete the purchase order item.
     */
    public function canDelete(User $actor, PurchaseOrderItem $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('delete purchase order item')
            && $this->activeChecker->canBeDeleted($target);
    }

    /**
     * Determine whether the user can restore the purchase order item.
     */
    public function canRestore(User $actor, PurchaseOrderItem $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('restore purchase order item')
            && $this->activeChecker->canBeRestoredOrForceDeleted($target);
    }

    /**
     * Determine whether the user can permanently delete the purchase order item.
     */
    public function canForceDelete(User $actor, PurchaseOrderItem $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('force delete purchase order item')
            && $this->activeChecker->canBeForceDeleted($target);
    }

    /**
     * Determine whether the user can bulk delete purchase order items.
     * Each row is still authorised individually.
     */
    public function canBulkDelete(User $actor): bool
    {
        return $actor->can('delete purchase order item');
    }

    /**
     * Determine whether the user can bulk restore purchase order items.
     * Each row is still authorised individually.
     */
    public function canBulkRestore(User $actor): bool
    {
        return $actor->can('restore purchase order item');
    }

    /**
     * Determine whether the user can import purchase order items.
     */
    public function canImport(User $actor): bool
    {
        return $actor->can('import purchase order item');
    }

    /**
     * Determine whether the user can export purchase order items.
     */
    public function canExport(User $actor): bool
    {
        return $actor->can('export purchase order item');
    }

    /**
     * Determine whether the item was created by a user who outranks the actor.
     *
     * Prevents admins from managing records created by super admins.
     */
    private function targetOutranksActor(User $actor, PurchaseOrderItem $target): bool
    {
        if ($this->roleChecker->isSuperAdmin($actor)) {
            return false;
        }

        $creator = $target->loadMissing('creator')->creator;

        if (! $creator instanceof User) {
            return false;
        }

        return $this->roleChecker->isSuperAdmin($creator);
    }
}
