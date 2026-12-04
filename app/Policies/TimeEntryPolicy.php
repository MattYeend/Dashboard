<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\TimeEntry;
use App\Models\User;
use App\Services\TimeEntries\PolicyAuthorisationService;

class TimeEntryPolicy
{
    /**
     * Inject the required services into the policy.
     */
    public function __construct(
        protected PolicyAuthorisationService $authorisationService
    ) {}

    /**
     * Determine whether the user can view any time entries.
     */
    public function viewAny(User $user): bool
    {
        return $this->authorisationService->canViewAny($user);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, TimeEntry $timeEntry): bool
    {
        return $this->authorisationService->canView($user, $timeEntry);
    }

    /**
     * Determine whether the user can create time entries.
     */
    public function create(User $user): bool
    {
        return $this->authorisationService->canCreate($user);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, TimeEntry $timeEntry): bool
    {
        return $this->authorisationService->canUpdate($user, $timeEntry);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, TimeEntry $timeEntry): bool
    {
        return $this->authorisationService->canDelete($user, $timeEntry);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, TimeEntry $timeEntry): bool
    {
        return $this->authorisationService->canRestore($user, $timeEntry);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, TimeEntry $timeEntry): bool
    {
        return $this->authorisationService->canForceDelete($user, $timeEntry);
    }

    /**
     * Determine whether the user can bulk delete time entries.
     */
    public function bulkDelete(User $user): bool
    {
        return $this->authorisationService->canBulkDelete($user);
    }

    /**
     * Determine whether the user can bulk restore time entries.
     */
    public function bulkRestore(User $user): bool
    {
        return $this->authorisationService->canBulkRestore($user);
    }

    /**
     * Determine whether the user can import time entries.
     */
    public function import(User $user): bool
    {
        return $this->authorisationService->canImport($user);
    }

    /**
     * Determine whether the user can export time entries.
     */
    public function export(User $user): bool
    {
        return $this->authorisationService->canExport($user);
    }
}
