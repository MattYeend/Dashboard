<?php

declare(strict_types=1);

namespace App\Services\Suppliers;

use App\Models\Supplier;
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
        return $actor->can('view any supplier');
    }

    public function canCreate(User $actor): bool
    {
        return $actor->can('create supplier');
    }

    public function canView(User $actor, Supplier $target): bool
    {
        return $this->withinBoundary($actor, $target)
            && $actor->can('view supplier')
            && $this->activeChecker->isActive($target);
    }

    public function canUpdate(User $actor, Supplier $target): bool
    {
        return $this->withinBoundary($actor, $target)
            && $actor->can('edit supplier')
            && $this->activeChecker->isEditable($target);
    }

    public function canDelete(User $actor, Supplier $target): bool
    {
        return $this->withinBoundary($actor, $target)
            && $actor->can('delete supplier')
            && $this->activeChecker->canBeDeleted($target);
    }

    public function canRestore(User $actor, Supplier $target): bool
    {
        return $this->withinBoundary($actor, $target)
            && $actor->can('restore supplier')
            && $this->activeChecker->canBeRestoredOrForceDeleted($target);
    }

    public function canForceDelete(User $actor, Supplier $target): bool
    {
        return $this->withinBoundary($actor, $target)
            && $this->roleChecker->isAdmin($actor)
            && $actor->can('force delete supplier')
            && $this->activeChecker->canBeRestoredOrForceDeleted($target);
    }

    public function canImport(User $actor): bool
    {
        return $actor->can('import supplier');
    }

    public function canExport(User $actor): bool
    {
        return $actor->can('export supplier');
    }

    /**
     * Tenant boundary plus the Super Admin outranking rule.
     */
    private function withinBoundary(User $actor, Supplier $target): bool
    {
        return $this->belongsToCurrentOrganisation($target)
            && ! $this->targetOutranksActor($actor, $target);
    }

    /**
     * A supplier created by a Super Admin can only be managed by a Super
     * Admin, matching the Companies module.
     */
    private function targetOutranksActor(User $actor, Supplier $target): bool
    {
        if ($this->roleChecker->isSuperAdmin($actor)) {
            return false;
        }

        $creator = $target->loadMissing('creator')->creator;

        return $creator instanceof User
            && $this->roleChecker->isSuperAdmin($creator);
    }
}
