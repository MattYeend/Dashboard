<?php

declare(strict_types=1);

namespace App\Services\Expenses;

use App\Models\Expense;
use Illuminate\Database\Eloquent\Model;

class FormatterService
{
    /**
     * Shape an expense for the frontend. Only allow-listed attributes are
     * returned, never the raw model.
     *
     * @return array<string, mixed>
     */
    public function format(Expense $expense): array
    {
        return [
            'id' => $expense->id,
            'reference' => $expense->reference,
            'user_id' => $expense->user_id,
            'description' => $expense->description,
            'category' => $expense->category,
            'supplier_id' => $expense->supplier_id,
            'purchase_order_id' => $expense->purchase_order_id,
            'incurred_on' => $expense->incurred_on->format('Y-m-d'),
            'amount' => $expense->amount,
            'tax_amount' => $expense->tax_amount,
            'total_amount' => $expense->total_amount,
            'currency' => $expense->currency,
            'payment_method' => $expense->payment_method,
            'is_reimbursable' => $expense->is_reimbursable,
            'submitted_at' => $expense->submitted_at?->toIso8601String(),
            'approved_at' => $expense->approved_at?->toIso8601String(),
            'approved_by' => $expense->approved_by,
            'rejected_at' => $expense->rejected_at?->toIso8601String(),
            'rejection_reason' => $expense->rejection_reason,
            'reimbursed_at' => $expense->reimbursed_at?->toIso8601String(),
            'status_id' => $expense->status_id,
            'meta' => $expense->meta,
            'created_at' => $expense->created_at,
            'updated_at' => $expense->updated_at,
            'deleted_at' => $expense->deleted_at,
            'restored_at' => $expense->restored_at,
            'claimant' => $this->named($expense->claimant),
            'supplier' => $this->named($expense->supplier),
            'purchaseOrder' => $expense->purchaseOrder
                ? ['id' => $expense->purchaseOrder->id, 'po_number' => $expense->purchaseOrder->po_number]
                : null,
            'approver' => $this->named($expense->approver),
            'status' => $expense->status
                ? [
                    'id' => $expense->status->id,
                    'title' => $expense->status->title,
                    'system_key' => $expense->status->system_key,
                    'background_colour' => $expense->status->background_colour,
                    'text_colour' => $expense->status->text_colour,
                ]
                : null,
            'creator' => $this->named($expense->creator),
            'updater' => $this->named($expense->updater),
            'deleter' => $this->named($expense->deleter),
            'restorer' => $this->named($expense->restorer),
        ];
    }

    /**
     * @return array{id: int, name: string}|null
     */
    private function named(?Model $model): ?array
    {
        return $model
            ? ['id' => (int) $model->getKey(), 'name' => (string) $model->getAttribute('name')]
            : null;
    }
}
