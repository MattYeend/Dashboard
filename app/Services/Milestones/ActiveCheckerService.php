<?php

declare(strict_types=1);

namespace App\Services\Milestones;

use App\Models\Milestone;
use App\Models\Project;

class ActiveCheckerService
{
    /**
     * Check if the milestone is active (not soft-deleted).
     */
    public function isActive(Milestone $milestone): bool
    {
        return ! $milestone->trashed();
    }

    /**
     * Check if the milestone is soft-deleted.
     */
    public function isTrashed(Milestone $milestone): bool
    {
        return $milestone->trashed();
    }

    /**
     * Check if the milestone can be edited.
     */
    public function isEditable(Milestone $milestone): bool
    {
        return $this->isActive($milestone);
    }

    /**
     * Check if the milestone is active and can be updated.
     */
    public function canBeModified(Milestone $milestone): bool
    {
        return $this->isEditable($milestone);
    }

    /**
     * Check if the milestone is active and can be soft-deleted.
     */
    public function canBeDeleted(Milestone $milestone): bool
    {
        return $this->isActive($milestone);
    }

    /**
     * Check if the milestone is soft-deleted and can be restored.
     */
    public function canBeRestoredOrForceDeleted(Milestone $milestone): bool
    {
        return $this->isTrashed($milestone);
    }

    /**
     * Check if the milestone is soft-deleted and can be force-deleted.
     */
    public function canBeForceDeleted(Milestone $milestone): bool
    {
        return $this->isTrashed($milestone);
    }

    /**
     * Check a Y-m-d due date against the project's start and due dates.
     *
     * A project date that is not set places no limit on that side.
     */
    public function dueDateIsWithinProject(Project $project, string $dueDate): bool
    {
        $start = $project->start_date?->toDateString();
        $end = $project->due_date?->toDateString();

        if ($start !== null && $dueDate < $start) {
            return false;
        }

        return ! ($end !== null && $dueDate > $end);
    }

    /**
     * Describe the project's date window for an error message.
     */
    public function projectWindowMessage(Project $project): string
    {
        $start = $project->start_date?->toDateString();
        $end = $project->due_date?->toDateString();

        return match (true) {
            $start !== null && $end !== null => "The due date must fall between the project start date ({$start}) and due date ({$end}).",
            $start !== null => "The due date must be on or after the project start date ({$start}).",
            $end !== null => "The due date must be on or before the project due date ({$end}).",
            default => 'The due date is not valid for this project.',
        };
    }
}
