<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Services\Users\PolicyAuthorisationService;

class UserPolicy
{
    /**
     * The authorisation service handling permission checks.
     */
    protected PolicyAuthorisationService $authorisationService;

    /**
     * Inject the required service into the policy.
     */
    public function __construct(
        PolicyAuthorisationService $authorisationService
    ) {
        $this->authorisationService = $authorisationService;
    }

    /**
     * Determine whether the user can view any models.
     *
     * Only admins can view the list of users.
     */
    public function viewAny(User $user): bool
    {
        return $this->authorisationService->canViewAny($user);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, User $target): bool
    {
        return $this->authorisationService->canView($user, $target);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $this->authorisationService->canCreate($user);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, User $target): bool
    {
        return $this->authorisationService->canUpdate($user, $target);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, User $target): bool
    {
        return $this->authorisationService->canDelete($user, $target);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, User $target): bool
    {
        return $this->authorisationService->canRestore($user, $target);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, User $target): bool
    {
        return $this->authorisationService->canForceDelete($user, $target);
    }

    /**
     * Determine whether the user can impersonate the target user.
     */
    public function impersonate(User $user, User $target): bool
    {
        return $this->authorisationService->canImpersonate($user, $target);
    }

    /**
     * Determine whether the user can assign roles to the target user.
     *
     * @param  array<int, string>  $functionalRoles
     */
    public function assignRole(
        User $user,
        User $target,
        string $tierRole,
        array $functionalRoles = []
    ): bool {
        return $this->authorisationService->canAssignRole($user, $target, $tierRole, $functionalRoles);
    }

    /**
     * Determine whether the user can bulk delete models.
     */
    public function bulkDelete(User $user): bool
    {
        return $this->authorisationService->isAdmin($user);
    }

    /**
     * Determine whether the user can bulk restore models.
     */
    public function bulkRestore(User $user): bool
    {
        return $this->authorisationService->isAdmin($user);
    }

    /**
     * Determine whether the user can import models.
     */
    public function import(User $user): bool
    {
        return $this->authorisationService->canImport($user);
    }

    /**
     * Determine whether the user can export models.
     */
    public function export(User $user): bool
    {
        return $this->authorisationService->canExport($user);
    }

    /**
     * Determine whether the user can view their own profile.
     */
    public function viewOwnProfile(User $user, User $target): bool
    {
        return $this->authorisationService->canViewOwnProfile($user, $target);
    }

    /**
     * Determine whether the user can edit their own profile.
     */
    public function editOwnProfile(User $user, User $target): bool
    {
        return $this->authorisationService->canEditOwnProfile($user, $target);
    }

    /**
     * Determine whether the user can delete their own profile.
     */
    public function deleteOwnProfile(User $user, User $target): bool
    {
        return $this->authorisationService->canDeleteOwnProfile($user, $target);
    }

    /**
     * Determine whether the user can change their own password.
     */
    public function changeOwnPassword(User $user, User $target): bool
    {
        return $this->authorisationService->canChangeOwnPassword($user, $target);
    }

    /**
     * Determine whether the user can view another user's profile.
     */
    public function viewOtherProfile(User $user, User $target): bool
    {
        return $this->authorisationService->canViewOtherProfile($user, $target);
    }
}
