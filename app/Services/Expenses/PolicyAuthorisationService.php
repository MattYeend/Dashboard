<?php

declare(strict_types=1);

namespace App\Services\Expenses;

use App\Models\Expense;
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
     * Check if the user is an admin or super admin.
     */
    public function isAdmin(User $user): bool
    {
        return $this->roleChecker->isAdmin($user);
    }

    public function canViewAny(User $actor): bool
    {
        return $actor->can('view any expense');
    }

    public function canCreate(User $actor): bool
    {
        return $actor->can('create expense');
    }

    public function canView(
        User $actor,
        Expense $target
    ): bool {
        return $this->withinBoundary($actor, $target)
            && $actor->can('view expense')
            && $this->activeChecker->isActive($target);
    }

    public function canUpdate(
        User $actor,
        Expense $target
    ): bool {
        return $this->withinBoundary($actor, $target)
            && $actor->can('edit expense')
            && $target->user_id === $actor->id
            && $this->activeChecker->isEditable($target);
    }

    /**
     * Permission and boundary checks for a workflow transition. Ownership and
     * status rules live in TransitionService, which reports them as
     * validation errors.
     */
    public function canTransition(
        User $actor,
        Expense $target,
        string $permission
    ): bool {
        return $this->withinBoundary($actor, $target)
            && $actor->can($permission)
            && $this->activeChecker->isActive($target);
    }

    public function canDelete(
        User $actor,
        Expense $target
    ): bool {
        return $this->withinBoundary($actor, $target)
            && $actor->can('delete expense')
            && $this->activeChecker->canBeDeleted($target);
    }

    public function canRestore(
        User $actor,
        Expense $target
    ): bool {
        return $this->withinBoundary($actor, $target)
            && $actor->can('restore expense')
            && $this->activeChecker->canBeRestoredOrForceDeleted($target);
    }

    public function canForceDelete(
        User $actor,
        Expense $target
    ): bool {
        return $this->withinBoundary($actor, $target)
            && $this->roleChecker->isAdmin($actor)
            && $actor->can('force delete expense')
            && $this->activeChecker->canBeRestoredOrForceDeleted($target);
    }

    public function canImport(User $actor): bool
    {
        return $actor->can('import expense');
    }

    public function canExport(User $actor): bool
    {
        return $actor->can('export expense');
    }

    /**
     * Tenant boundary plus the Super Admin outranking rule.
     */
    private function withinBoundary(
        User $actor,
        Expense $target
    ): bool {
        return $this->belongsToCurrentOrganisation($target)
            && ! $this->targetOutranksActor($actor, $target);
    }

    /**
     * An expense claimed or created by a Super Admin can only be managed by a
     * Super Admin.
     */
    private function targetOutranksActor(
        User $actor,
        Expense $target
    ): bool {
        if ($this->roleChecker->isSuperAdmin($actor)) {
            return false;
        }

        $target->loadMissing(['claimant', 'creator']);

        foreach ([$target->claimant, $target->creator] as $owner) {
            if ($owner instanceof User && $this->roleChecker->isSuperAdmin($owner)) {
                return true;
            }
        }

        return false;
    }
}
