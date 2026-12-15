<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrderStatuses;

use App\Models\PurchaseOrderStatus;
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
     * Determine whether the user can view any purchase order statuses.
     */
    public function canViewAny(User $actor): bool
    {
        return $actor->can('view purchase order statuses');
    }

    /**
     * Determine whether the user can create purchase order statuses.
     */
    public function canCreate(User $actor): bool
    {
        return $actor->can('create purchase order statuses');
    }

    /**
     * Determine whether the user can view the purchase order status.
     */
    public function canView(User $actor, PurchaseOrderStatus $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target)) {
            return false;
        }

        return $actor->can('view purchase order statuses')
            && $this->activeChecker->isActive($target);
    }

    /**
     * Determine whether the user can update the purchase order status.
     */
    public function canUpdate(User $actor, PurchaseOrderStatus $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target)) {
            return false;
        }

        return $actor->can('edit purchase order statuses')
            && $this->activeChecker->isActive($target);
    }

    /**
     * Determine whether the user can delete the purchase order status.
     */
    public function canDelete(User $actor, PurchaseOrderStatus $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target)) {
            return false;
        }

        return $actor->can('delete purchase order statuses')
            && $this->activeChecker->canBeDeleted($target);
    }

    /**
     * Determine whether the user can restore the purchase order status.
     */
    public function canRestore(User $actor, PurchaseOrderStatus $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target)) {
            return false;
        }

        return $actor->can('restore purchase order statuses')
            && $this->activeChecker->canBeRestoredOrForceDeleted($target);
    }

    /**
     * Determine whether the user can permanently delete the purchase order status.
     */
    public function canForceDelete(User $actor, PurchaseOrderStatus $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target)) {
            return false;
        }

        return $this->activeChecker->canUserPerformAction(
            $actor,
            'restoreOrForceDelete',
            $target
        );
    }

    /**
     * Determine whether the user can import purchase order statuses.
     */
    public function canImport(User $actor): bool
    {
        return $actor->can('import purchase order statuses');
    }

    /**
     * Determine whether the user can export purchase order statuses.
     */
    public function canExport(User $actor): bool
    {
        return $actor->can('export purchase order statuses');
    }
}
