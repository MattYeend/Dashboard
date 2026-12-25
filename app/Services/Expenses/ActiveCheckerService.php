<?php

declare(strict_types=1);

namespace App\Services\Expenses;

use App\Models\Expense;
use App\Models\ExpenseStatus;

class ActiveCheckerService
{
    /**
     * Only draft and rejected expenses may be edited or deleted.
     *
     * @var array<int, string>
     */
    private const OPEN_STATUSES = [
        ExpenseStatus::KEY_DRAFT,
        ExpenseStatus::KEY_REJECTED,
    ];

    /**
     * Check if the expense is not soft deleted.
     */
    public function isActive(Expense $expense): bool
    {
        return ! $expense->trashed();
    }

    /**
     * Only active draft or rejected expenses can be edited.
     */
    public function isEditable(Expense $expense): bool
    {
        return $this->isActive($expense) && $this->isOpen($expense);
    }

    /**
     * Only active draft or rejected expenses can be deleted.
     */
    public function canBeDeleted(Expense $expense): bool
    {
        return $this->isEditable($expense);
    }

    /**
     * Only soft-deleted expenses can be restored or force deleted.
     */
    public function canBeRestoredOrForceDeleted(Expense $expense): bool
    {
        return $expense->trashed();
    }

    private function isOpen(Expense $expense): bool
    {
        $expense->loadMissing('status');

        return in_array($expense->status?->system_key, self::OPEN_STATUSES, true);
    }
}
