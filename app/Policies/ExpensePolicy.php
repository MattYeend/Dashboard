<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Expense;
use App\Models\User;
use App\Services\Expenses\PolicyAuthorisationService;

class ExpensePolicy
{
    /**
     * Inject the required services into the policy.
     */
    public function __construct(
        protected PolicyAuthorisationService $authorisationService
    ) {}

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $this->authorisationService->canViewAny($user);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Expense $expense): bool
    {
        return $this->authorisationService->canView($user, $expense);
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
    public function update(User $user, Expense $expense): bool
    {
        return $this->authorisationService->canUpdate($user, $expense);
    }

    /**
     * Determine whether the user can submit the model for approval.
     */
    public function submit(User $user, Expense $expense): bool
    {
        return $this->authorisationService->canTransition($user, $expense, 'submit expense');
    }

    /**
     * Determine whether the user can approve the model.
     */
    public function approve(User $user, Expense $expense): bool
    {
        return $this->authorisationService->canTransition($user, $expense, 'approve expense');
    }

    /**
     * Determine whether the user can reject the model.
     */
    public function reject(User $user, Expense $expense): bool
    {
        return $this->authorisationService->canTransition($user, $expense, 'reject expense');
    }

    /**
     * Determine whether the user can reimburse the model.
     */
    public function reimburse(User $user, Expense $expense): bool
    {
        return $this->authorisationService->canTransition($user, $expense, 'reimburse expense');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Expense $expense): bool
    {
        return $this->authorisationService->canDelete($user, $expense);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Expense $expense): bool
    {
        return $this->authorisationService->canRestore($user, $expense);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Expense $expense): bool
    {
        return $this->authorisationService->canForceDelete($user, $expense);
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
}
