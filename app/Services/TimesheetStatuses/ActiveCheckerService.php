<?php

declare(strict_types=1);

namespace App\Services\TimesheetStatuses;

use App\Models\TimesheetStatus;

class ActiveCheckerService
{
    /**
     * Check if the timesheet status is active (not soft-deleted).
     */
    public function isActive(TimesheetStatus $timesheetStatus): bool
    {
        return ! $timesheetStatus->trashed();
    }

    /**
     * Check if the timesheet status is soft-deleted.
     */
    public function isTrashed(TimesheetStatus $timesheetStatus): bool
    {
        return $timesheetStatus->trashed();
    }

    /**
     * Check if the timesheet status is a protected system status.
     */
    public function isSystem(TimesheetStatus $timesheetStatus): bool
    {
        return $timesheetStatus->isSystem();
    }

    /**
     * Check if the timesheet status is active and can be updated.
     */
    public function canBeModified(TimesheetStatus $timesheetStatus): bool
    {
        return $this->isActive($timesheetStatus);
    }

    /**
     * Check if the title can be changed. System statuses keep their title
     * because their system_key drives workflow code.
     */
    public function canBeRenamed(TimesheetStatus $timesheetStatus): bool
    {
        return $this->isActive($timesheetStatus) && ! $this->isSystem($timesheetStatus);
    }

    /**
     * Check if the timesheet status is active, not a system status, and can be soft-deleted.
     */
    public function canBeDeleted(TimesheetStatus $timesheetStatus): bool
    {
        return $this->isActive($timesheetStatus) && ! $this->isSystem($timesheetStatus);
    }

    /**
     * Check if the timesheet status is soft-deleted and can be restored.
     */
    public function canBeRestoredOrForceDeleted(TimesheetStatus $timesheetStatus): bool
    {
        return $this->isTrashed($timesheetStatus);
    }

    /**
     * Check if the timesheet status is soft-deleted, not a system status, and can be force-deleted.
     */
    public function canBeForceDeleted(TimesheetStatus $timesheetStatus): bool
    {
        return $this->isTrashed($timesheetStatus) && ! $this->isSystem($timesheetStatus);
    }
}
