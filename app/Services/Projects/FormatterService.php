<?php

declare(strict_types=1);

namespace App\Services\Projects;

use App\Models\Project;

class FormatterService
{
    /**
     * Shape a project for the frontend. Only whitelisted attributes
     * are returned, never the raw model.
     *
     * @return array<string, mixed>
     */
    public function format(Project $project): array
    {
        return [
            'id' => $project->id,
            'code' => $project->code,
            'name' => $project->name,
            'description' => $project->description,
            'owner_id' => $project->owner_id,
            'company_id' => $project->company_id,
            'start_date' => $project->start_date?->format('Y-m-d'),
            'due_date' => $project->due_date?->format('Y-m-d'),
            'completed_at' => $project->completed_at?->format('Y-m-d\TH:i'),
            'budget_hours' => $project->budget_hours,
            'status_id' => $project->status_id,
            'meta' => $project->meta,
            'created_at' => $project->created_at,
            'updated_at' => $project->updated_at,
            'deleted_at' => $project->deleted_at,
            'restored_at' => $project->restored_at,
            'owner' => $project->owner ? ['id' => $project->owner->id, 'name' => $project->owner->name] : null,
            'company' => $project->company ? ['id' => $project->company->id, 'name' => $project->company->name] : null,
            'status' => $project->status ? [
                'id' => $project->status->id,
                'title' => $project->status->title,
                'system_key' => $project->status->system_key,
                'background_colour' => $project->status->background_colour,
                'text_colour' => $project->status->text_colour,
            ] : null,
            'creator' => $project->creator ? ['id' => $project->creator->id, 'name' => $project->creator->name] : null,
            'updater' => $project->updater ? ['id' => $project->updater->id, 'name' => $project->updater->name] : null,
            'deleter' => $project->deleter ? ['id' => $project->deleter->id, 'name' => $project->deleter->name] : null,
            'restorer' => $project->restorer ? ['id' => $project->restorer->id, 'name' => $project->restorer->name] : null,
        ];
    }
}
