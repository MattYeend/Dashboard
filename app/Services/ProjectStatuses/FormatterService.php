<?php

declare(strict_types=1);

namespace App\Services\ProjectStatuses;

use App\Models\ProjectStatus;

class FormatterService
{
    /**
     * Shape a project status for the frontend. Only whitelisted attributes
     * are returned, never the raw model.
     *
     * @return array<string, mixed>
     */
    public function format(ProjectStatus $projectStatus): array
    {
        return [
            'id' => $projectStatus->id,
            'title' => $projectStatus->title,
            'description' => $projectStatus->description,
            'system_key' => $projectStatus->system_key,
            'is_system' => $projectStatus->isSystem(),
            'background_colour' => $projectStatus->background_colour,
            'text_colour' => $projectStatus->text_colour,
            'meta' => $projectStatus->meta,
            'created_at' => $projectStatus->created_at,
            'updated_at' => $projectStatus->updated_at,
            'deleted_at' => $projectStatus->deleted_at,
            'restored_at' => $projectStatus->restored_at,
            'creator' => $projectStatus->creator ? ['id' => $projectStatus->creator->id, 'name' => $projectStatus->creator->name] : null,
            'updater' => $projectStatus->updater ? ['id' => $projectStatus->updater->id, 'name' => $projectStatus->updater->name] : null,
            'deleter' => $projectStatus->deleter ? ['id' => $projectStatus->deleter->id, 'name' => $projectStatus->deleter->name] : null,
            'restorer' => $projectStatus->restorer ? ['id' => $projectStatus->restorer->id, 'name' => $projectStatus->restorer->name] : null,
        ];
    }
}
