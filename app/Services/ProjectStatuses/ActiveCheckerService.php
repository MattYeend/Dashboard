<?php

declare(strict_types=1);

namespace App\Services\ProjectStatuses;

use App\Models\ProjectStatus;

class ActiveCheckerService
{
    /**
     * Check if the project status is active (not soft-deleted).
     */
    public function isActive(ProjectStatus $projectStatus): bool
    {
        return ! $projectStatus->trashed();
    }

    /**
     * Check if the project status is soft-deleted.
     */
    public function isTrashed(ProjectStatus $projectStatus): bool
    {
        return $projectStatus->trashed();
    }

    /**
     * Check if the project status is a protected system status.
     */
    public function isSystem(ProjectStatus $projectStatus): bool
    {
        return $projectStatus->isSystem();
    }

    /**
     * Check if the project status is active and can be updated.
     */
    public function canBeModified(ProjectStatus $projectStatus): bool
    {
        return $this->isActive($projectStatus);
    }

    /**
     * Check if the title can be changed. System statuses keep their title
     * because their system_key drives workflow code.
     */
    public function canBeRenamed(ProjectStatus $projectStatus): bool
    {
        return $this->isActive($projectStatus) && ! $this->isSystem($projectStatus);
    }

    /**
     * Check if the project status is active, not a system status, and can be soft-deleted.
     */
    public function canBeDeleted(ProjectStatus $projectStatus): bool
    {
        return $this->isActive($projectStatus) && ! $this->isSystem($projectStatus);
    }

    /**
     * Check if the project status is soft-deleted and can be restored.
     */
    public function canBeRestoredOrForceDeleted(ProjectStatus $projectStatus): bool
    {
        return $this->isTrashed($projectStatus);
    }

    /**
     * Check if the project status is soft-deleted, not a system status, and can be force-deleted.
     */
    public function canBeForceDeleted(ProjectStatus $projectStatus): bool
    {
        return $this->isTrashed($projectStatus) && ! $this->isSystem($projectStatus);
    }
}
