<?php

declare(strict_types=1);

namespace App\Services\Expenses;

use App\Models\Expense;
use App\Models\ExpenseStatus;
use Illuminate\Support\Carbon;

class DataPreparationService
{
    /**
     * Attributes a request may change. Status, ownership, totals, workflow
     * timestamps and audit columns are never accepted.
     *
     * @var array<int, string>
     */
    private const UPDATABLE = [
        'description',
        'category',
        'supplier_id',
        'purchase_order_id',
        'incurred_on',
        'amount',
        'tax_amount',
        'currency',
        'payment_method',
        'is_reimbursable',
        'meta',
    ];

    /**
     * Prepare data for a new expense. It always starts as a draft and the
     * total is always calculated here.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepareForCreation(array $data): array
    {
        $payload = [];

        foreach (self::UPDATABLE as $field) {
            $payload[$field] = $this->normalise($field, $data[$field] ?? null);
        }

        $payload['total_amount'] = $this->total($payload['amount'], $payload['tax_amount']);
        $payload['status_id'] = ExpenseStatus::idForKey(ExpenseStatus::KEY_DRAFT);

        return $payload;
    }

    /**
     * Prepare data for an update. Only the allow-listed keys that were sent
     * are changed.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepareForUpdate(
        array $data,
        Expense $expense
    ): array {
        $payload = [];

        foreach (array_intersect(self::UPDATABLE, array_keys($data)) as $field) {
            $payload[$field] = $this->normalise($field, $data[$field]);
        }

        $payload['total_amount'] = $this->total(
            $payload['amount'] ?? $expense->amount,
            $payload['tax_amount'] ?? $expense->tax_amount,
        );

        return $payload;
    }

    private function normalise(
        string $field,
        mixed $value
    ): mixed {
        return match ($field) {
            'description' => trim((string) $value),
            'supplier_id', 'purchase_order_id' => $value === null || $value === '' ? null : (int) $value,
            'incurred_on' => Carbon::parse((string) $value)->startOfDay(),
            'amount', 'tax_amount' => number_format((float) ($value ?? 0), 2, '.', ''),
            'currency' => strtoupper((string) ($value ?: config('currencies.default'))),
            'is_reimbursable' => (bool) ($value ?? true),
            default => $value === '' ? null : $value,
        };
    }

    private function total(
        mixed $amount,
        mixed $tax
    ): string {
        return bcadd((string) $amount, (string) ($tax ?? '0'), 2);
    }
}
