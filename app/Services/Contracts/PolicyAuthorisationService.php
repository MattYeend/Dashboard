<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Models\Contract;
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
     * Check if user is a regular user, admin, or super admin.
     */
    public function isUser(User $user): bool
    {
        return $this->roleChecker->isUser($user);
    }

    /**
     * Check if user is admin or super admin.
     */
    public function isAdmin(User $user): bool
    {
        return $this->roleChecker->isAdmin($user);
    }

    /**
     * Check if contract is active (not soft-deleted).
     */
    public function isActive(Contract $contract): bool
    {
        return $this->activeChecker->isActive($contract);
    }

    /**
     * Check if contract is soft-deleted.
     */
    public function isTrashed(Contract $contract): bool
    {
        return $this->activeChecker->isTrashed($contract);
    }

    /**
     * Determine whether the user can view any contracts.
     */
    public function canViewAny(User $actor): bool
    {
        return $actor->can('view any contract');
    }

    /**
     * Determine whether the user can create contracts.
     */
    public function canCreate(User $actor): bool
    {
        return $actor->can('create contract');
    }

    /**
     * Determine whether the user can view the contract.
     */
    public function canView(
        User $actor, 
        Contract $target
        ): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('view contract')
            && $this->activeChecker->isActive($target);
    }

    /**
     * Determine whether the user can update the contract.
     */
    public function canUpdate(
        User $actor, 
        Contract $target
        ): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('edit contract')
            && $this->activeChecker->isEditable($target);
    }

    /**
     * Determine whether the user can delete the contract.
     */
    public function canDelete(
        User $actor, 
        Contract $target
        ): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('delete contract')
            && $this->activeChecker->canBeDeleted($target);
    }

    /**
     * Determine whether the user can restore the contract.
     */
    public function canRestore(
        User $actor, 
        Contract $target
        ): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('restore contract')
            && $this->activeChecker->canBeRestoredOrForceDeleted($target);
    }

    /**
     * Determine whether the user can permanently delete the contract.
     */
    public function canForceDelete(
        User $actor, 
        Contract $target
        ): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $this->roleChecker->isAdmin($actor)
            && $actor->can('force delete contract')
            && $this->activeChecker->canBeRestoredOrForceDeleted($target);
    }

    /**
     * Determine whether the user can import contracts.
     */
    public function canImport(User $actor): bool
    {
        return $actor->can('import contract');
    }

    /**
     * Determine whether the user can export contracts.
     */
    public function canExport(User $actor): bool
    {
        return $actor->can('export contract');
    }

    /**
     * Determine whether the contract is owned or was created by a user who
     * outranks the actor.
     *
     * Prevents admins from managing contracts belonging to super admins.
     */
    private function targetOutranksActor(
        User $actor, 
        Contract $target
        ): bool
    {
        if ($this->roleChecker->isSuperAdmin($actor)) {
            return false;
        }

        $target->loadMissing(['owner', 'creator']);

        foreach ([$target->owner, $target->creator] as $user) {
            if ($user instanceof User && $this->roleChecker->isSuperAdmin($user)) {
                return true;
            }
        }

        return false;
    }
}
