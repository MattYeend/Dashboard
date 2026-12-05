<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Timesheet;
use App\Models\User;
use App\Services\Timesheets\PolicyAuthorisationService;

class TimesheetPolicy
{
    /**
     * Inject the required services into the policy.
     */
    public function __construct(
        protected PolicyAuthorisationService $authorisationService
    ) {}

    /**
     * Determine whether the user can view any timesheets.
     */
    public function viewAny(User $user): bool
    {
        return $this->authorisationService->canViewAny($user);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Timesheet $timesheet): bool
    {
        return $this->authorisationService->canView($user, $timesheet);
    }

    /**
     * Determine whether the user can create timesheets.
     */
    public function create(User $user): bool
    {
        return $this->authorisationService->canCreate($user);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Timesheet $timesheet): bool
    {
        return $this->authorisationService->canUpdate($user, $timesheet);
    }

    /**
     * Determine whether the user can submit the model for approval.
     */
    public function submit(User $user, Timesheet $timesheet): bool
    {
        return $this->authorisationService->canSubmit($user, $timesheet);
    }

    /**
     * Determine whether the user can approve the model.
     */
    public function approve(User $user, Timesheet $timesheet): bool
    {
        return $this->authorisationService->canApprove($user, $timesheet);
    }

    /**
     * Determine whether the user can reject the model.
     */
    public function reject(User $user, Timesheet $timesheet): bool
    {
        return $this->authorisationService->canApprove($user, $timesheet);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Timesheet $timesheet): bool
    {
        return $this->authorisationService->canDelete($user, $timesheet);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Timesheet $timesheet): bool
    {
        return $this->authorisationService->canRestore($user, $timesheet);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Timesheet $timesheet): bool
    {
        return $this->authorisationService->canForceDelete($user, $timesheet);
    }

    /**
     * Determine whether the user can bulk delete timesheets.
     */
    public function bulkDelete(User $user): bool
    {
        return $this->authorisationService->canBulkDelete($user);
    }

    /**
     * Determine whether the user can bulk restore timesheets.
     */
    public function bulkRestore(User $user): bool
    {
        return $this->authorisationService->canBulkRestore($user);
    }

    /**
     * Determine whether the user can import timesheets.
     */
    public function import(User $user): bool
    {
        return $this->authorisationService->canImport($user);
    }

    /**
     * Determine whether the user can export timesheets.
     */
    public function export(User $user): bool
    {
        return $this->authorisationService->canExport($user);
    }
}
