<?php

declare(strict_types=1);

namespace App\Services\Timesheets;

use App\Models\Timesheet;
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
     * Check if the timesheet is active (not soft-deleted).
     */
    public function isActive(Timesheet $timesheet): bool
    {
        return $this->activeChecker->isActive($timesheet);
    }

    /**
     * Check if the timesheet is soft-deleted.
     */
    public function isTrashed(Timesheet $timesheet): bool
    {
        return $this->activeChecker->isTrashed($timesheet);
    }

    /**
     * Check whether the user owns the timesheet.
     */
    public function isOwner(User $actor, Timesheet $target): bool
    {
        return $target->user_id !== null && $target->user_id === $actor->id;
    }

    /**
     * Determine whether the user can view the timesheet list. Users who can
     * only see their own timesheets receive a list scoped to them.
     */
    public function canViewAny(User $actor): bool
    {
        return $actor->can('view any timesheet')
            || $actor->can('view timesheet')
            || $actor->can('approve timesheet');
    }

    /**
     * Determine whether the user can create timesheets.
     */
    public function canCreate(User $actor): bool
    {
        return $actor->can('create timesheet');
    }

    /**
     * Determine whether the user can view the timesheet.
     */
    public function canView(User $actor, Timesheet $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        if (! $this->activeChecker->isActive($target)) {
            return false;
        }

        return $actor->can('view any timesheet')
            || $actor->can('approve timesheet')
            || ($actor->can('view timesheet') && $this->isOwner($actor, $target));
    }

    /**
     * Determine whether the user can update the timesheet.
     *
     * Only the owner can, and only while the status allows editing.
     */
    public function canUpdate(User $actor, Timesheet $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('edit timesheet')
            && $this->isOwner($actor, $target)
            && $this->activeChecker->canBeModified($target);
    }

    /**
     * Determine whether the user can submit the timesheet.
     *
     * Only the owner can, and only while the status allows editing.
     */
    public function canSubmit(User $actor, Timesheet $target): bool
    {
        return $this->canUpdate($actor, $target);
    }

    /**
     * Determine whether the user can approve or reject the timesheet.
     *
     * Self approval and the current status are enforced by TransitionService,
     * which reports them as validation errors.
     */
    public function canApprove(User $actor, Timesheet $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('approve timesheet') && $this->activeChecker->isActive($target);
    }

    /**
     * Determine whether the user can delete the timesheet.
     *
     * Only the owner can, and only while the status allows deleting.
     */
    public function canDelete(User $actor, Timesheet $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('delete timesheet')
            && $this->isOwner($actor, $target)
            && $this->activeChecker->canBeDeleted($target);
    }

    /**
     * Determine whether the user can restore the timesheet.
     */
    public function canRestore(User $actor, Timesheet $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('restore timesheet')
            && $this->isOwner($actor, $target)
            && $this->activeChecker->canBeRestoredOrForceDeleted($target);
    }

    /**
     * Determine whether the user can permanently delete the timesheet.
     */
    public function canForceDelete(User $actor, Timesheet $target): bool
    {
        if (! $this->belongsToCurrentOrganisation($target) || $this->targetOutranksActor($actor, $target)) {
            return false;
        }

        return $actor->can('force delete timesheet')
            && $this->activeChecker->canBeForceDeleted($target);
    }

    /**
     * Determine whether the user can bulk delete timesheets.
     * Each row is still authorised individually.
     */
    public function canBulkDelete(User $actor): bool
    {
        return $actor->can('delete timesheet');
    }

    /**
     * Determine whether the user can bulk restore timesheets.
     * Each row is still authorised individually.
     */
    public function canBulkRestore(User $actor): bool
    {
        return $actor->can('restore timesheet');
    }

    /**
     * Determine whether the user can import timesheets.
     */
    public function canImport(User $actor): bool
    {
        return $actor->can('import timesheet');
    }

    /**
     * Determine whether the user can export timesheets. The export itself is
     * scoped to the timesheets the user can see.
     */
    public function canExport(User $actor): bool
    {
        return $actor->can('export timesheet');
    }

    /**
     * Determine whether the timesheet was created by a user who outranks the actor.
     *
     * Prevents admins from managing records created by super admins.
     */
    private function targetOutranksActor(User $actor, Timesheet $target): bool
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
