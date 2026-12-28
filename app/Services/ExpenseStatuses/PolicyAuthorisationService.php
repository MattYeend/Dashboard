<?php

declare(strict_types=1);

namespace App\Services\ExpenseStatuses;

use App\Models\ExpenseStatus;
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
     * Determine whether the user can view any expense statuses.
     */
    public function canViewAny(User $actor): bool
    {
        return $actor->can('view expense statuses');
    }

    /**
     * Determine whether the user can create expense statuses.
     */
    public function canCreate(User $actor): bool
    {
        return $actor->can('create expense statuses');
    }

    /**
     * Determine whether the user can view the expense status.
     */
    public function canView(
        User $actor,
        ExpenseStatus $target
    ): bool {
        if (! $this->belongsToCurrentOrganisation($target)) {
            return false;
        }

        return $actor->can('view expense statuses')
            && $this->activeChecker->isActive($target);
    }

    /**
     * Determine whether the user can update the expense status.
     */
    public function canUpdate(
        User $actor,
        ExpenseStatus $target
    ): bool {
        if (! $this->belongsToCurrentOrganisation($target)) {
            return false;
        }

        return $actor->can('edit expense statuses')
            && $this->activeChecker->isActive($target);
    }

    /**
     * Determine whether the user can delete the expense status.
     */
    public function canDelete(
        User $actor,
        ExpenseStatus $target
    ): bool {
        if (! $this->belongsToCurrentOrganisation($target)) {
            return false;
        }

        return $actor->can('delete expense statuses')
            && $this->activeChecker->canBeDeleted($target);
    }

    /**
     * Determine whether the user can restore the expense status.
     */
    public function canRestore(
        User $actor,
        ExpenseStatus $target
    ): bool {
        if (! $this->belongsToCurrentOrganisation($target)) {
            return false;
        }

        return $actor->can('restore expense statuses')
            && $this->activeChecker->canBeRestoredOrForceDeleted($target);
    }

    /**
     * Determine whether the user can permanently delete the expense status.
     */
    public function canForceDelete(
        User $actor,
        ExpenseStatus $target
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
     * Determine whether the user can import expense statuses.
     */
    public function canImport(User $actor): bool
    {
        return $actor->can('import expense statuses');
    }

    /**
     * Determine whether the user can export expense statuses.
     */
    public function canExport(User $actor): bool
    {
        return $actor->can('export expense statuses');
    }
}
