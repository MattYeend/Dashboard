<?php

declare(strict_types=1);

namespace App\Services\Projects;

use App\Models\Project;
use App\Models\ProjectStatus;

class ActiveCheckerService
{
    /**
     * System status keys in which a project may be edited.
     *
     * @var array<int, string>
     */
    public const EDITABLE_STATUSES = [
        ProjectStatus::KEY_PLANNING,
        ProjectStatus::KEY_ACTIVE,
        ProjectStatus::KEY_ON_HOLD,
    ];

    /**
     * System status keys in which a project may be deleted.
     *
     * @var array<int, string>
     */
    public const DELETABLE_STATUSES = [
        ProjectStatus::KEY_PLANNING,
        ProjectStatus::KEY_CANCELLED,
    ];

    /**
     * Check if the project is active (not soft-deleted).
     */
    public function isActive(Project $project): bool
    {
        return ! $project->trashed();
    }

    /**
     * Check if the project is soft-deleted.
     */
    public function isTrashed(Project $project): bool
    {
        return $project->trashed();
    }

    /**
     * Check if the project is in a status that allows editing.
     */
    public function isEditable(Project $project): bool
    {
        return $this->hasKey($project, self::EDITABLE_STATUSES);
    }

    /**
     * Check if the project is active and in a status that allows editing.
     */
    public function canBeModified(Project $project): bool
    {
        return $this->isActive($project) && $this->isEditable($project);
    }

    /**
     * Check if the project is active and in a status that allows deleting.
     */
    public function canBeDeleted(Project $project): bool
    {
        return $this->isActive($project) && $this->hasKey($project, self::DELETABLE_STATUSES);
    }

    /**
     * Check if the project is soft-deleted and can be restored.
     */
    public function canBeRestoredOrForceDeleted(Project $project): bool
    {
        return $this->isTrashed($project);
    }

    /**
     * Check if the project is soft-deleted and can be force-deleted.
     */
    public function canBeForceDeleted(Project $project): bool
    {
        return $this->isTrashed($project);
    }

    /**
     * Describe a list of status keys for an error message.
     *
     * @param  array<int, string>  $keys
     */
    public function describe(array $keys): string
    {
        return implode(', ', array_map(
            fn (string $key): string => str_replace('_', ' ', $key),
            $keys
        ));
    }

    /**
     * Check whether the project holds one of the given status keys.
     *
     * @param  array<int, string>  $keys
     */
    private function hasKey(Project $project, array $keys): bool
    {
        $project->loadMissing('status');

        return in_array($project->status?->system_key, $keys, true);
    }
}
