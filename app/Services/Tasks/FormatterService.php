<?php

declare(strict_types=1);

namespace App\Services\Tasks;

use App\Models\Task;

class FormatterService
{
    /**
     * Format a single task with all data.
     *
     * @return array<string, mixed>
     */
    public function format(Task $task): array
    {
        return [
            'id' => $task->id,
            'title' => $task->title,
            'description' => $task->description,
            'due_date' => $task->due_date?->format('Y-m-d'),
            'assigned_date' => $task->assigned_date?->format('Y-m-d'),
            'assigned_to' => $task->assigned_to,
            'status_id' => $task->status_id,
            'meta' => $task->meta,
            'tags' => $task->tags->map(fn ($tag) => [
                'id' => $tag->id,
                'name' => $tag->name,
            ])->all(),
            'created_at' => $task->created_at,
            'updated_at' => $task->updated_at,
            'deleted_at' => $task->deleted_at,
            'restored_at' => $task->restored_at,
            'creator' => $task->creator ? ['id' => $task->creator->id, 'name' => $task->creator->name] : null,
            'updater' => $task->updater ? ['id' => $task->updater->id, 'name' => $task->updater->name] : null,
            'deleter' => $task->deleter ? ['id' => $task->deleter->id, 'name' => $task->deleter->name] : null,
            'restorer' => $task->restorer ? ['id' => $task->restorer->id, 'name' => $task->restorer->name] : null,
            'assignee' => $task->assignee ? [
                'id' => $task->assignee->id,
                'name' => $task->assignee->name,
            ] : null,
            'status' => $task->status ? [
                'id' => $task->status->id,
                'title' => $task->status->title,
                'system_key' => $task->status->system_key,
                'background_colour' => $task->status->background_colour,
                'text_colour' => $task->status->text_colour,
            ] : null,
            'project' => $task->project === null ? null : [
                'id' => $task->project->id,
                'name' => $task->project->name,
                'code' => $task->project->code,
            ],
            'milestone' => $task->milestone === null ? null : [
                'id' => $task->milestone->id,
                'title' => $task->milestone->title,
            ],
        ];
    }

    /**
     * Format a task as a slim calendar event (title, date, status colours, link).
     *
     * @return array<string, mixed>
     */
    public function formatForCalendar(Task $task): array
    {
        return [
            'id' => $task->id,
            'title' => $task->title,
            'start' => $task->due_date?->toDateString() ?? $task->assigned_date?->toDateString(),
            'background_colour' => $task->status?->background_colour,
            'text_colour' => $task->status?->text_colour,
            'show_url' => route('tasks.show', $task->id),
        ];
    }
}
