<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ProjectStatus;
use App\Models\User;
use App\Services\ProjectStatuses\PolicyAuthorisationService;

class ProjectStatusPolicy
{
    /**
     * Inject the required services into the policy.
     */
    public function __construct(
        protected PolicyAuthorisationService $authorisationService
    ) {}

    /**
     * Determine whether the user can view any project statuses.
     */
    public function viewAny(User $user): bool
    {
        return $this->authorisationService->canViewAny($user);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, ProjectStatus $projectStatus): bool
    {
        return $this->authorisationService->canView($user, $projectStatus);
    }

    /**
     * Determine whether the user can create project statuses.
     */
    public function create(User $user): bool
    {
        return $this->authorisationService->canCreate($user);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, ProjectStatus $projectStatus): bool
    {
        return $this->authorisationService->canUpdate($user, $projectStatus);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, ProjectStatus $projectStatus): bool
    {
        return $this->authorisationService->canDelete($user, $projectStatus);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, ProjectStatus $projectStatus): bool
    {
        return $this->authorisationService->canRestore($user, $projectStatus);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, ProjectStatus $projectStatus): bool
    {
        return $this->authorisationService->canForceDelete($user, $projectStatus);
    }

    /**
     * Determine whether the user can bulk delete project statuses.
     */
    public function bulkDelete(User $user): bool
    {
        return $this->authorisationService->canBulkDelete($user);
    }

    /**
     * Determine whether the user can bulk restore project statuses.
     */
    public function bulkRestore(User $user): bool
    {
        return $this->authorisationService->canBulkRestore($user);
    }

    /**
     * Determine whether the user can import project statuses.
     */
    public function import(User $user): bool
    {
        return $this->authorisationService->canImport($user);
    }

    /**
     * Determine whether the user can export project statuses.
     */
    public function export(User $user): bool
    {
        return $this->authorisationService->canExport($user);
    }
}
