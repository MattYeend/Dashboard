<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Models\PurchaseOrder;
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
     * Check if the user is an admin or super admin.
     */
    public function isAdmin(User $user): bool
    {
        return $this->roleChecker->isAdmin($user);
    }

    public function canViewAny(User $actor): bool
    {
        return $actor->can('view any purchase order');
    }

    public function canCreate(User $actor): bool
    {
        return $actor->can('create purchase order');
    }

    public function canView(User $actor, PurchaseOrder $target): bool
    {
        return $this->withinBoundary($actor, $target)
            && $actor->can('view purchase order')
            && $this->activeChecker->isActive($target);
    }

    public function canUpdate(User $actor, PurchaseOrder $target): bool
    {
        return $this->withinBoundary($actor, $target)
            && $actor->can('edit purchase order')
            && $this->activeChecker->isEditable($target);
    }

    public function canDelete(User $actor, PurchaseOrder $target): bool
    {
        return $this->withinBoundary($actor, $target)
            && $actor->can('delete purchase order')
            && $this->activeChecker->canBeDeleted($target);
    }

    public function canRestore(User $actor, PurchaseOrder $target): bool
    {
        return $this->withinBoundary($actor, $target)
            && $actor->can('restore purchase order')
            && $this->activeChecker->canBeRestoredOrForceDeleted($target);
    }

    public function canForceDelete(User $actor, PurchaseOrder $target): bool
    {
        return $this->withinBoundary($actor, $target)
            && $this->roleChecker->isAdmin($actor)
            && $actor->can('force delete purchase order')
            && $this->activeChecker->canBeRestoredOrForceDeleted($target);
    }

    public function canImport(User $actor): bool
    {
        return $actor->can('import purchase order');
    }

    public function canExport(User $actor): bool
    {
        return $actor->can('export purchase order');
    }

    public function canSend(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->can('send purchase order') && $this->canView($user, $purchaseOrder);
    }

    public function canReceive(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->can('receive purchase order') && $this->canView($user, $purchaseOrder);
    }

    public function canCancel(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->can('cancel purchase order') && $this->canView($user, $purchaseOrder);
    }

    /**
     * Tenant boundary plus the Super Admin outranking rule.
     */
    private function withinBoundary(User $actor, PurchaseOrder $target): bool
    {
        return $this->belongsToCurrentOrganisation($target)
            && ! $this->targetOutranksActor($actor, $target);
    }

    /**
     * A purchase order created by a Super Admin can only be managed by a
     * Super Admin, matching the Suppliers module.
     */
    private function targetOutranksActor(User $actor, PurchaseOrder $target): bool
    {
        if ($this->roleChecker->isSuperAdmin($actor)) {
            return false;
        }

        $creator = $target->loadMissing('creator')->creator;

        return $creator instanceof User
            && $this->roleChecker->isSuperAdmin($creator);
    }
}
