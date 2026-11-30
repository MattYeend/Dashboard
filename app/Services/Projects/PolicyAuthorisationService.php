<?php

declare(strict_types=1);

namespace App\Services\Projects;

use App\Models\Project;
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
     * Check if the project is active (not soft-deleted).
     */
    public function isActive(Project $project): bool
    {
        return $this->activeChecker->isActive($project);
    }

    /**
     * Check if the project is soft-deleted.
     */
    public function isTrashed(Project $project): bool
    {
        return $this->activeChecker->isTrashed($project);
    }

    /**
     * Determine whether the user can view any projects.
     */
    public function canViewAny(User $actor): bool
    {
        return $actor->can('view any project');
    }

    /**
     * Determine whether the user can create projects.
     */
    public function canCreate(User $actor): bool
    {
        return $actor->can('create project');
    }

    /**
     * Determine whether the user can view the project.
     */
    public function canView(User $actor, Project $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('view project')
            && $this->activeChecker->isActive($target);
    }

    /**
     * Determine whether the user can update the project.
     *
     * Only projects in an editable status can be updated.
     */
    public function canUpdate(User $actor, Project $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('edit project')
            && $this->activeChecker->canBeModified($target);
    }

    /**
     * Determine whether the user can delete the project.
     *
     * Only projects in a deletable status can be deleted.
     */
    public function canDelete(User $actor, Project $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('delete project')
            && $this->activeChecker->canBeDeleted($target);
    }

    /**
     * Determine whether the user can restore the project.
     */
    public function canRestore(User $actor, Project $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('restore project')
            && $this->activeChecker->canBeRestoredOrForceDeleted($target);
    }

    /**
     * Determine whether the user can permanently delete the project.
     */
    public function canForceDelete(User $actor, Project $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('force delete project')
            && $this->activeChecker->canBeForceDeleted($target);
    }

    /**
     * Determine whether the user can bulk delete projects.
     * Each row is still authorised individually.
     */
    public function canBulkDelete(User $actor): bool
    {
        return $actor->can('delete project');
    }

    /**
     * Determine whether the user can bulk restore projects.
     * Each row is still authorised individually.
     */
    public function canBulkRestore(User $actor): bool
    {
        return $actor->can('restore project');
    }

    /**
     * Determine whether the user can import projects.
     */
    public function canImport(User $actor): bool
    {
        return $actor->can('import project');
    }

    /**
     * Determine whether the user can export projects.
     */
    public function canExport(User $actor): bool
    {
        return $actor->can('export project');
    }

    /**
     * Determine whether the project was created by a user who outranks the actor.
     *
     * Prevents admins from managing records created by super admins.
     */
    private function targetOutranksActor(User $actor, Project $target): bool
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
