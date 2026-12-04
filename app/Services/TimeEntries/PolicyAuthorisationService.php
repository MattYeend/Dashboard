<?php

declare(strict_types=1);

namespace App\Services\TimeEntries;

use App\Models\TimeEntry;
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
     * Check if the time entry is active (not soft-deleted).
     */
    public function isActive(TimeEntry $timeEntry): bool
    {
        return $this->activeChecker->isActive($timeEntry);
    }

    /**
     * Check if the time entry is soft-deleted.
     */
    public function isTrashed(TimeEntry $timeEntry): bool
    {
        return $this->activeChecker->isTrashed($timeEntry);
    }

    /**
     * Check whether the user owns the time entry.
     */
    public function isOwner(User $actor, TimeEntry $target): bool
    {
        return $target->user_id !== null && $target->user_id === $actor->id;
    }

    /**
     * Determine whether the user can view the time entry list. Users who can
     * only see their own entries receive a list scoped to them.
     */
    public function canViewAny(User $actor): bool
    {
        return $actor->can('view any time entry') || $actor->can('view time entry');
    }

    /**
     * Determine whether the user can create time entries.
     */
    public function canCreate(User $actor): bool
    {
        return $actor->can('create time entry');
    }

    /**
     * Determine whether the user can view the time entry.
     */
    public function canView(User $actor, TimeEntry $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        if (! $this->activeChecker->isActive($target)) {
            return false;
        }

        return $actor->can('view any time entry')
            || ($actor->can('view time entry') && $this->isOwner($actor, $target));
    }

    /**
     * Determine whether the user can update the time entry.
     *
     * Only the owner can, and only while the timesheet is open.
     */
    public function canUpdate(User $actor, TimeEntry $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('edit time entry')
            && $this->isOwner($actor, $target)
            && $this->activeChecker->canBeModified($target);
    }

    /**
     * Determine whether the user can delete the time entry.
     *
     * Only the owner can, and only while the timesheet is open.
     */
    public function canDelete(User $actor, TimeEntry $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('delete time entry')
            && $this->isOwner($actor, $target)
            && $this->activeChecker->canBeDeleted($target);
    }

    /**
     * Determine whether the user can restore the time entry.
     */
    public function canRestore(User $actor, TimeEntry $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('restore time entry')
            && $this->isOwner($actor, $target)
            && $this->activeChecker->canBeRestoredOrForceDeleted($target);
    }

    /**
     * Determine whether the user can permanently delete the time entry.
     */
    public function canForceDelete(User $actor, TimeEntry $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('force delete time entry')
            && $this->activeChecker->canBeForceDeleted($target);
    }

    /**
     * Determine whether the user can bulk delete time entries.
     * Each row is still authorised individually.
     */
    public function canBulkDelete(User $actor): bool
    {
        return $actor->can('delete time entry');
    }

    /**
     * Determine whether the user can bulk restore time entries.
     * Each row is still authorised individually.
     */
    public function canBulkRestore(User $actor): bool
    {
        return $actor->can('restore time entry');
    }

    /**
     * Determine whether the user can import time entries.
     */
    public function canImport(User $actor): bool
    {
        return $actor->can('import time entry');
    }

    /**
     * Determine whether the user can export time entries. The export itself
     * is scoped to the time entries the user can see.
     */
    public function canExport(User $actor): bool
    {
        return $actor->can('export time entry');
    }

    /**
     * Determine whether the time entry was created by a user who outranks the actor.
     *
     * Prevents admins from managing records created by super admins.
     */
    private function targetOutranksActor(User $actor, TimeEntry $target): bool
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
