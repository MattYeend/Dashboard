<?php

declare(strict_types=1);

namespace App\Services\ContractStatuses;

use App\Models\ContractStatus;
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
     * Determine whether the user can view any contract statuses.
     */
    public function canViewAny(User $actor): bool
    {
        return $actor->can('view contract statuses');
    }

    /**
     * Determine whether the user can create contract statuses.
     */
    public function canCreate(User $actor): bool
    {
        return $actor->can('create contract statuses');
    }

    /**
     * Determine whether the user can view the contract status.
     */
    public function canView(
        User $actor,
        ContractStatus $target
    ): bool {
        if (! $this->belongsToCurrentOrganisation($target)) {
            return false;
        }

        return $actor->can('view contract statuses')
            && $this->activeChecker->isActive($target);
    }

    /**
     * Determine whether the user can update the contract status.
     */
    public function canUpdate(
        User $actor,
        ContractStatus $target
    ): bool {
        if (! $this->belongsToCurrentOrganisation($target)) {
            return false;
        }

        return $actor->can('edit contract statuses')
            && $this->activeChecker->isActive($target);
    }

    /**
     * Determine whether the user can delete the contract status.
     */
    public function canDelete(
        User $actor,
        ContractStatus $target
    ): bool {
        if (! $this->belongsToCurrentOrganisation($target)) {
            return false;
        }

        return $actor->can('delete contract statuses')
            && $this->activeChecker->canBeDeleted($target);
    }

    /**
     * Determine whether the user can restore the contract status.
     */
    public function canRestore(
        User $actor,
        ContractStatus $target
    ): bool {
        if (! $this->belongsToCurrentOrganisation($target)) {
            return false;
        }

        return $actor->can('restore contract statuses')
            && $this->activeChecker->canBeRestoredOrForceDeleted($target);
    }

    /**
     * Determine whether the user can permanently delete the contract status.
     */
    public function canForceDelete(
        User $actor,
        ContractStatus $target
    ): bool {
        if (! $this->belongsToCurrentOrganisation($target)) {
            return false;
        }

        return $this->activeChecker->canUserPerformAction(
            $actor,
            'restoreOrForceDelete',
            $target
        );
    }

    /**
     * Determine whether the user can import contract statuses.
     */
    public function canImport(User $actor): bool
    {
        return $actor->can('import contract statuses');
    }

    /**
     * Determine whether the user can export contract statuses.
     */
    public function canExport(User $actor): bool
    {
        return $actor->can('export contract statuses');
    }
}
