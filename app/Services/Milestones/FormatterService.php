<?php

declare(strict_types=1);

namespace App\Services\Milestones;

use App\Models\Milestone;

class FormatterService
{
    /**
     * Shape a milestone for the frontend. Only whitelisted attributes
     * are returned, never the raw model.
     *
     * @return array<string, mixed>
     */
    public function format(Milestone $milestone): array
    {
        return [
            'id' => $milestone->id,
            'project_id' => $milestone->project_id,
            'title' => $milestone->title,
            'description' => $milestone->description,
            'due_date' => $milestone->due_date?->format('Y-m-d'),
            'completed_at' => $milestone->completed_at?->format('Y-m-d\TH:i'),
            'state' => $milestone->state(),
            'is_completed' => $milestone->isCompleted(),
            'position' => $milestone->position,
            'meta' => $milestone->meta,
            'created_at' => $milestone->created_at,
            'updated_at' => $milestone->updated_at,
            'deleted_at' => $milestone->deleted_at,
            'restored_at' => $milestone->restored_at,
            'project' => $milestone->project ? ['id' => $milestone->project->id, 'name' => $milestone->project->name] : null,
            'creator' => $milestone->creator ? ['id' => $milestone->creator->id, 'name' => $milestone->creator->name] : null,
            'updater' => $milestone->updater ? ['id' => $milestone->updater->id, 'name' => $milestone->updater->name] : null,
            'deleter' => $milestone->deleter ? ['id' => $milestone->deleter->id, 'name' => $milestone->deleter->name] : null,
            'restorer' => $milestone->restorer ? ['id' => $milestone->restorer->id, 'name' => $milestone->restorer->name] : null,
        ];
    }
}
