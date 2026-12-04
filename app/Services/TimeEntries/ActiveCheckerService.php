<?php

declare(strict_types=1);

namespace App\Services\TimeEntries;

use App\Models\TimeEntry;
use App\Models\Timesheet;
use App\Models\TimesheetStatus;

class ActiveCheckerService
{
    /**
     * Timesheet system status keys in which time entries are read-only.
     *
     * @var array<int, string>
     */
    public const LOCKED_TIMESHEET_STATUSES = [
        TimesheetStatus::KEY_SUBMITTED,
        TimesheetStatus::KEY_APPROVED,
    ];

    /**
     * Check if the time entry is active (not soft-deleted).
     */
    public function isActive(TimeEntry $timeEntry): bool
    {
        return ! $timeEntry->trashed();
    }

    /**
     * Check if the time entry is soft-deleted.
     */
    public function isTrashed(TimeEntry $timeEntry): bool
    {
        return $timeEntry->trashed();
    }

    /**
     * Check whether a timesheet is submitted or approved. A missing
     * timesheet is never locked.
     *
     * Uses loadMissing() so it is safe under Model::shouldBeStrict().
     */
    public function timesheetIsLocked(?Timesheet $timesheet): bool
    {
        if ($timesheet === null) {
            return false;
        }

        $timesheet->loadMissing('status');

        return in_array($timesheet->status?->system_key, self::LOCKED_TIMESHEET_STATUSES, true);
    }

    /**
     * Check if the entry's timesheet allows changes.
     */
    public function isEditable(TimeEntry $timeEntry): bool
    {
        $timeEntry->loadMissing('timesheet');

        return ! $this->timesheetIsLocked($timeEntry->timesheet);
    }

    /**
     * Check if the entry is active and its timesheet allows changes.
     */
    public function canBeModified(TimeEntry $timeEntry): bool
    {
        return $this->isActive($timeEntry) && $this->isEditable($timeEntry);
    }

    /**
     * Check if the entry is active and its timesheet allows changes.
     */
    public function canBeDeleted(TimeEntry $timeEntry): bool
    {
        return $this->isActive($timeEntry) && $this->isEditable($timeEntry);
    }

    /**
     * Check if the entry is soft-deleted and can be restored.
     */
    public function canBeRestoredOrForceDeleted(TimeEntry $timeEntry): bool
    {
        return $this->isTrashed($timeEntry);
    }

    /**
     * Check if the entry is soft-deleted and can be force-deleted.
     */
    public function canBeForceDeleted(TimeEntry $timeEntry): bool
    {
        return $this->isTrashed($timeEntry);
    }

    /**
     * The message for a week whose timesheet is submitted or approved.
     */
    public function lockedMessage(): string
    {
        return 'Time cannot be added, changed or removed once its timesheet has been '
            .'submitted or approved ('.$this->describe(self::LOCKED_TIMESHEET_STATUSES).').';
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
}
