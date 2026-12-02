<?php

declare(strict_types=1);

namespace App\Services\Projects;

use App\Models\Project;

class ProgressService
{
    /**
     * Calculate task progress and overdue milestones for a project.
     *
     * @return array{total: int, completed: int, percentage: int, overdue_milestones: int}
     */
    public function for(Project $project): array
    {
        $total = $project->tasks()->count();

        $completed = $project->tasks()
            ->whereHas('status', fn ($query) => $query->where('system_key', 'completed'))
            ->count();

        $overdueMilestones = $project->milestones()
            ->whereNull('completed_at')
            ->whereDate('due_date', '<', today())
            ->count();

        return [
            'total' => $total,
            'completed' => $completed,
            'percentage' => $total === 0 ? 0 : (int) round(($completed / $total) * 100),
            'overdue_milestones' => $overdueMilestones,
        ];
    }
}
