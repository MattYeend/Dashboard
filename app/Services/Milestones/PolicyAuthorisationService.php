<?php

declare(strict_types=1);

namespace App\Services\Milestones;

use App\Models\Milestone;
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
     * Check if the milestone is active (not soft-deleted).
     */
    public function isActive(Milestone $milestone): bool
    {
        return $this->activeChecker->isActive($milestone);
    }

    /**
     * Check if the milestone is soft-deleted.
     */
    public function isTrashed(Milestone $milestone): bool
    {
        return $this->activeChecker->isTrashed($milestone);
    }

    /**
     * Determine whether the user can view any milestones.
     */
    public function canViewAny(User $actor): bool
    {
        return $actor->can('view any milestone');
    }

    /**
     * Determine whether the user can create milestones.
     */
    public function canCreate(User $actor): bool
    {
        return $actor->can('create milestone');
    }

    /**
     * Determine whether the user can view the milestone.
     */
    public function canView(User $actor, Milestone $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('view milestone')
            && $this->activeChecker->isActive($target);
    }

    /**
     * Determine whether the user can update the milestone.
     */
    public function canUpdate(User $actor, Milestone $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('edit milestone')
            && $this->activeChecker->canBeModified($target);
    }

    /**
     * Determine whether the user can delete the milestone.
     */
    public function canDelete(User $actor, Milestone $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('delete milestone')
            && $this->activeChecker->canBeDeleted($target);
    }

    /**
     * Determine whether the user can restore the milestone.
     */
    public function canRestore(User $actor, Milestone $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('restore milestone')
            && $this->activeChecker->canBeRestoredOrForceDeleted($target);
    }

    /**
     * Determine whether the user can permanently delete the milestone.
     */
    public function canForceDelete(User $actor, Milestone $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('force delete milestone')
            && $this->activeChecker->canBeForceDeleted($target);
    }

    /**
     * Determine whether the user can bulk delete milestones.
     * Each row is still authorised individually.
     */
    public function canBulkDelete(User $actor): bool
    {
        return $actor->can('delete milestone');
    }

    /**
     * Determine whether the user can bulk restore milestones.
     * Each row is still authorised individually.
     */
    public function canBulkRestore(User $actor): bool
    {
        return $actor->can('restore milestone');
    }

    /**
     * Determine whether the user can import milestones.
     */
    public function canImport(User $actor): bool
    {
        return $actor->can('import milestone');
    }

    /**
     * Determine whether the user can export milestones.
     */
    public function canExport(User $actor): bool
    {
        return $actor->can('export milestone');
    }

    /**
     * Determine whether the milestone was created by a user who outranks the actor.
     *
     * Prevents admins from managing records created by super admins.
     */
    private function targetOutranksActor(User $actor, Milestone $target): bool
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
