<?php

declare(strict_types=1);

namespace App\Services\ContractStatuses;

use App\Models\ContractStatus;

class FormatterService
{
    /**
     * Format a single contract status with all data.
     *
     * @return array<string, mixed>
     */
    public function format(ContractStatus $contractStatus): array
    {
        return [
            'id' => $contractStatus->id,
            'title' => $contractStatus->title,
            'description' => $contractStatus->description,
            'background_colour' => $contractStatus->background_colour,
            'text_colour' => $contractStatus->text_colour,
            'system_key' => $contractStatus->system_key,
            'is_system' => $contractStatus->isSystem(),
            'meta' => $contractStatus->meta,
            'created_at' => $contractStatus->created_at,
            'updated_at' => $contractStatus->updated_at,
            'deleted_at' => $contractStatus->deleted_at,
            'restored_at' => $contractStatus->restored_at,
            'creator' => $contractStatus->creator ? ['id' => $contractStatus->creator->id, 'name' => $contractStatus->creator->name] : null,
            'updater' => $contractStatus->updater ? ['id' => $contractStatus->updater->id, 'name' => $contractStatus->updater->name] : null,
            'deleter' => $contractStatus->deleter ? ['id' => $contractStatus->deleter->id, 'name' => $contractStatus->deleter->name] : null,
            'restorer' => $contractStatus->restorer ? ['id' => $contractStatus->restorer->id, 'name' => $contractStatus->restorer->name] : null,
        ];
    }
}
