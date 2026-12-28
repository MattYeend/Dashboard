<?php

declare(strict_types=1);

namespace App\Services\Expenses;

use App\Models\Expense;
use Illuminate\Validation\ValidationException;

class ReceiptCheckService
{
    /**
     * Refuse an expense over the configured limit that has no receipt.
     * Soft deleted attachments do not count.
     *
     * @throws ValidationException
     */
    public function assertPresent(Expense $expense): void
    {
        $limit = number_format((float) config('expenses.receipt_required_above'), 2, '.', '');

        if (bccomp((string) $expense->total_amount, $limit, 2) !== 1) {
            return;
        }

        if (! $expense->attachments()->exists()) {
            throw ValidationException::withMessages([
                'receipt' => 'A receipt is required for this amount.',
            ]);
        }
    }
}
