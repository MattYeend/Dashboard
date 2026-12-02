<?php

declare(strict_types=1);

namespace App\Services\TimesheetStatuses;

use App\Models\TimesheetStatus;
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
     * Check if the timesheet status is active (not soft-deleted).
     */
    public function isActive(TimesheetStatus $timesheetStatus): bool
    {
        return $this->activeChecker->isActive($timesheetStatus);
    }

    /**
     * Check if the timesheet status is soft-deleted.
     */
    public function isTrashed(TimesheetStatus $timesheetStatus): bool
    {
        return $this->activeChecker->isTrashed($timesheetStatus);
    }

    /**
     * Determine whether the user can view any timesheet statuses.
     */
    public function canViewAny(User $actor): bool
    {
        return $actor->can('view timesheet statuses');
    }

    /**
     * Determine whether the user can create timesheet statuses.
     */
    public function canCreate(User $actor): bool
    {
        return $actor->can('create timesheet statuses');
    }

    /**
     * Determine whether the user can view the timesheet status.
     */
    public function canView(User $actor, TimesheetStatus $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('view timesheet statuses')
            && $this->activeChecker->isActive($target);
    }

    /**
     * Determine whether the user can update the timesheet status.
     */
    public function canUpdate(User $actor, TimesheetStatus $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('edit timesheet statuses')
            && $this->activeChecker->canBeModified($target);
    }

    /**
     * Determine whether the user can delete the timesheet status.
     */
    public function canDelete(User $actor, TimesheetStatus $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('delete timesheet statuses')
            && $this->activeChecker->canBeDeleted($target);
    }

    /**
     * Determine whether the user can restore the timesheet status.
     */
    public function canRestore(User $actor, TimesheetStatus $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('restore timesheet statuses')
            && $this->activeChecker->canBeRestoredOrForceDeleted($target);
    }

    /**
     * Determine whether the user can permanently delete the timesheet status.
     */
    public function canForceDelete(User $actor, TimesheetStatus $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('force delete timesheet statuses')
            && $this->activeChecker->canBeForceDeleted($target);
    }

    /**
     * Determine whether the user can bulk delete timesheet statuses.
     * Each row is still authorised individually.
     */
    public function canBulkDelete(User $actor): bool
    {
        return $actor->can('delete timesheet statuses');
    }

    /**
     * Determine whether the user can bulk restore timesheet statuses.
     * Each row is still authorised individually.
     */
    public function canBulkRestore(User $actor): bool
    {
        return $actor->can('restore timesheet statuses');
    }

    /**
     * Determine whether the user can import timesheet statuses.
     */
    public function canImport(User $actor): bool
    {
        return $actor->can('import timesheet statuses');
    }

    /**
     * Determine whether the user can export timesheet statuses.
     */
    public function canExport(User $actor): bool
    {
        return $actor->can('export timesheet statuses');
    }

    /**
     * Determine whether the timesheet status was created by a user who outranks the actor.
     *
     * Prevents admins from managing records created by super admins.
     */
    private function targetOutranksActor(User $actor, TimesheetStatus $target): bool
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
