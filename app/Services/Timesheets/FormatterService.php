<?php

declare(strict_types=1);

namespace App\Services\Timesheets;

use App\Models\Timesheet;

class FormatterService
{
    /**
     * Shape a timesheet for the frontend. Only whitelisted attributes
     * are returned, never the raw model.
     *
     * @return array<string, mixed>
     */
    public function format(Timesheet $timesheet): array
    {
        $totalMinutes = $timesheet->total_minutes ?? 0;

        return [
            'id' => $timesheet->id,
            'user_id' => $timesheet->user_id,
            'week_start' => $timesheet->week_start->format('Y-m-d'),
            'week_end' => $timesheet->weekEnd()->format('Y-m-d'),
            'total_minutes' => $totalMinutes,
            'total_hours' => round($totalMinutes / 60, 2),
            'submitted_at' => $timesheet->submitted_at?->format('Y-m-d\TH:i'),
            'approved_at' => $timesheet->approved_at?->format('Y-m-d\TH:i'),
            'approved_by' => $timesheet->approved_by,
            'rejected_at' => $timesheet->rejected_at?->format('Y-m-d\TH:i'),
            'rejection_reason' => $timesheet->rejection_reason,
            'status_id' => $timesheet->status_id,
            'meta' => $timesheet->meta,
            'created_at' => $timesheet->created_at,
            'updated_at' => $timesheet->updated_at,
            'deleted_at' => $timesheet->deleted_at,
            'restored_at' => $timesheet->restored_at,
            'user' => $timesheet->user ? ['id' => $timesheet->user->id, 'name' => $timesheet->user->name] : null,
            'approver' => $timesheet->approver ? ['id' => $timesheet->approver->id, 'name' => $timesheet->approver->name] : null,
            'status' => $timesheet->status ? [
                'id' => $timesheet->status->id,
                'title' => $timesheet->status->title,
                'system_key' => $timesheet->status->system_key,
                'background_colour' => $timesheet->status->background_colour,
                'text_colour' => $timesheet->status->text_colour,
            ] : null,
            'creator' => $timesheet->creator ? ['id' => $timesheet->creator->id, 'name' => $timesheet->creator->name] : null,
            'updater' => $timesheet->updater ? ['id' => $timesheet->updater->id, 'name' => $timesheet->updater->name] : null,
            'deleter' => $timesheet->deleter ? ['id' => $timesheet->deleter->id, 'name' => $timesheet->deleter->name] : null,
            'restorer' => $timesheet->restorer ? ['id' => $timesheet->restorer->id, 'name' => $timesheet->restorer->name] : null,
        ];
    }
}
