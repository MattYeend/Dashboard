<?php

declare(strict_types=1);

namespace App\Services\ProjectStatuses;

use App\Models\ProjectStatus;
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
     * Check if the project status is active (not soft-deleted).
     */
    public function isActive(ProjectStatus $projectStatus): bool
    {
        return $this->activeChecker->isActive($projectStatus);
    }

    /**
     * Check if the project status is soft-deleted.
     */
    public function isTrashed(ProjectStatus $projectStatus): bool
    {
        return $this->activeChecker->isTrashed($projectStatus);
    }

    /**
     * Determine whether the user can view any project statuses.
     */
    public function canViewAny(User $actor): bool
    {
        return $actor->can('view project statuses');
    }

    /**
     * Determine whether the user can create project statuses.
     */
    public function canCreate(User $actor): bool
    {
        return $actor->can('create project statuses');
    }

    /**
     * Determine whether the user can view the project status.
     */
    public function canView(User $actor, ProjectStatus $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('view project statuses')
            && $this->activeChecker->isActive($target);
    }

    /**
     * Determine whether the user can update the project status.
     */
    public function canUpdate(User $actor, ProjectStatus $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('edit project statuses')
            && $this->activeChecker->canBeModified($target);
    }

    /**
     * Determine whether the user can delete the project status.
     */
    public function canDelete(User $actor, ProjectStatus $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('delete project statuses')
            && $this->activeChecker->canBeDeleted($target);
    }

    /**
     * Determine whether the user can restore the project status.
     */
    public function canRestore(User $actor, ProjectStatus $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('restore project statuses')
            && $this->activeChecker->canBeRestoredOrForceDeleted($target);
    }

    /**
     * Determine whether the user can permanently delete the project status.
     */
    public function canForceDelete(User $actor, ProjectStatus $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('force delete project statuses')
            && $this->activeChecker->canBeForceDeleted($target);
    }

    /**
     * Determine whether the user can bulk delete project statuses.
     * Each row is still authorised individually.
     */
    public function canBulkDelete(User $actor): bool
    {
        return $actor->can('delete project statuses');
    }

    /**
     * Determine whether the user can bulk restore project statuses.
     * Each row is still authorised individually.
     */
    public function canBulkRestore(User $actor): bool
    {
        return $actor->can('restore project statuses');
    }

    /**
     * Determine whether the user can import project statuses.
     */
    public function canImport(User $actor): bool
    {
        return $actor->can('import project statuses');
    }

    /**
     * Determine whether the user can export project statuses.
     */
    public function canExport(User $actor): bool
    {
        return $actor->can('export project statuses');
    }

    /**
     * Determine whether the project status was created by a user who outranks the actor.
     *
     * Prevents admins from managing records created by super admins.
     */
    private function targetOutranksActor(User $actor, ProjectStatus $target): bool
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
