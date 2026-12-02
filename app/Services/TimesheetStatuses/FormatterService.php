<?php

declare(strict_types=1);

namespace App\Services\TimesheetStatuses;

use App\Models\TimesheetStatus;

class FormatterService
{
    /**
     * Shape a timesheet status for the frontend. Only whitelisted attributes
     * are returned, never the raw model.
     *
     * @return array<string, mixed>
     */
    public function format(TimesheetStatus $timesheetStatus): array
    {
        return [
            'id' => $timesheetStatus->id,
            'title' => $timesheetStatus->title,
            'description' => $timesheetStatus->description,
            'system_key' => $timesheetStatus->system_key,
            'is_system' => $timesheetStatus->isSystem(),
            'background_colour' => $timesheetStatus->background_colour,
            'text_colour' => $timesheetStatus->text_colour,
            'meta' => $timesheetStatus->meta,
            'created_at' => $timesheetStatus->created_at,
            'updated_at' => $timesheetStatus->updated_at,
            'deleted_at' => $timesheetStatus->deleted_at,
            'restored_at' => $timesheetStatus->restored_at,
            'creator' => $timesheetStatus->creator ? ['id' => $timesheetStatus->creator->id, 'name' => $timesheetStatus->creator->name] : null,
            'updater' => $timesheetStatus->updater ? ['id' => $timesheetStatus->updater->id, 'name' => $timesheetStatus->updater->name] : null,
            'deleter' => $timesheetStatus->deleter ? ['id' => $timesheetStatus->deleter->id, 'name' => $timesheetStatus->deleter->name] : null,
            'restorer' => $timesheetStatus->restorer ? ['id' => $timesheetStatus->restorer->id, 'name' => $timesheetStatus->restorer->name] : null,
        ];
    }
}
