<?php

declare(strict_types=1);

namespace App\Services\ExpenseStatuses;

use App\Models\ExpenseStatus;

class FormatterService
{
    /**
     * Format a single expense status with all data.
     *
     * @return array<string, mixed>
     */
    public function format(ExpenseStatus $expenseStatus): array
    {
        return [
            'id' => $expenseStatus->id,
            'title' => $expenseStatus->title,
            'description' => $expenseStatus->description,
            'background_colour' => $expenseStatus->background_colour,
            'text_colour' => $expenseStatus->text_colour,
            'system_key' => $expenseStatus->system_key,
            'is_system' => $expenseStatus->isSystem(),
            'meta' => $expenseStatus->meta,
            'created_at' => $expenseStatus->created_at,
            'updated_at' => $expenseStatus->updated_at,
            'deleted_at' => $expenseStatus->deleted_at,
            'restored_at' => $expenseStatus->restored_at,
            'creator' => $expenseStatus->creator ? ['id' => $expenseStatus->creator->id, 'name' => $expenseStatus->creator->name] : null,
            'updater' => $expenseStatus->updater ? ['id' => $expenseStatus->updater->id, 'name' => $expenseStatus->updater->name] : null,
            'deleter' => $expenseStatus->deleter ? ['id' => $expenseStatus->deleter->id, 'name' => $expenseStatus->deleter->name] : null,
            'restorer' => $expenseStatus->restorer ? ['id' => $expenseStatus->restorer->id, 'name' => $expenseStatus->restorer->name] : null,
        ];
    }
}
