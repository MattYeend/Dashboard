<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\TimesheetStatus;
use App\Models\User;
use App\Services\TimesheetStatuses\PolicyAuthorisationService;

class TimesheetStatusPolicy
{
    /**
     * Inject the required services into the policy.
     */
    public function __construct(
        protected PolicyAuthorisationService $authorisationService
    ) {}

    /**
     * Determine whether the user can view any timesheet statuses.
     */
    public function viewAny(User $user): bool
    {
        return $this->authorisationService->canViewAny($user);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, TimesheetStatus $timesheetStatus): bool
    {
        return $this->authorisationService->canView($user, $timesheetStatus);
    }

    /**
     * Determine whether the user can create timesheet statuses.
     */
    public function create(User $user): bool
    {
        return $this->authorisationService->canCreate($user);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, TimesheetStatus $timesheetStatus): bool
    {
        return $this->authorisationService->canUpdate($user, $timesheetStatus);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, TimesheetStatus $timesheetStatus): bool
    {
        return $this->authorisationService->canDelete($user, $timesheetStatus);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, TimesheetStatus $timesheetStatus): bool
    {
        return $this->authorisationService->canRestore($user, $timesheetStatus);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, TimesheetStatus $timesheetStatus): bool
    {
        return $this->authorisationService->canForceDelete($user, $timesheetStatus);
    }

    /**
     * Determine whether the user can bulk delete timesheet statuses.
     */
    public function bulkDelete(User $user): bool
    {
        return $this->authorisationService->canBulkDelete($user);
    }

    /**
     * Determine whether the user can bulk restore timesheet statuses.
     */
    public function bulkRestore(User $user): bool
    {
        return $this->authorisationService->canBulkRestore($user);
    }

    /**
     * Determine whether the user can import timesheet statuses.
     */
    public function import(User $user): bool
    {
        return $this->authorisationService->canImport($user);
    }

    /**
     * Determine whether the user can export timesheet statuses.
     */
    public function export(User $user): bool
    {
        return $this->authorisationService->canExport($user);
    }
}
