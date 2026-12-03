<?php

declare(strict_types=1);

namespace App\Services\Timesheets;

use App\Models\Timesheet;
use App\Models\TimesheetStatus;

class ActiveCheckerService
{
    /**
     * System status keys in which a timesheet may be edited.
     *
     * @var array<int, string>
     */
    public const EDITABLE_STATUSES = [
        TimesheetStatus::KEY_DRAFT,
        TimesheetStatus::KEY_REJECTED,
    ];

    /**
     * System status keys in which a timesheet may be deleted.
     *
     * @var array<int, string>
     */
    public const DELETABLE_STATUSES = [
        TimesheetStatus::KEY_DRAFT,
    ];

    /**
     * Check if the timesheet is active (not soft-deleted).
     */
    public function isActive(Timesheet $timesheet): bool
    {
        return ! $timesheet->trashed();
    }

    /**
     * Check if the timesheet is soft-deleted.
     */
    public function isTrashed(Timesheet $timesheet): bool
    {
        return $timesheet->trashed();
    }

    /**
     * Check if the timesheet is in a status that allows editing.
     */
    public function isEditable(Timesheet $timesheet): bool
    {
        return $this->hasKey($timesheet, self::EDITABLE_STATUSES);
    }

    /**
     * Check if the timesheet is active and in a status that allows editing.
     */
    public function canBeModified(Timesheet $timesheet): bool
    {
        return $this->isActive($timesheet) && $this->isEditable($timesheet);
    }

    /**
     * Check if the timesheet is active and in a status that allows deleting.
     */
    public function canBeDeleted(Timesheet $timesheet): bool
    {
        return $this->isActive($timesheet) && $this->hasKey($timesheet, self::DELETABLE_STATUSES);
    }

    /**
     * Check if the timesheet is soft-deleted and can be restored.
     */
    public function canBeRestoredOrForceDeleted(Timesheet $timesheet): bool
    {
        return $this->isTrashed($timesheet);
    }

    /**
     * Check if the timesheet is soft-deleted and can be force-deleted.
     */
    public function canBeForceDeleted(Timesheet $timesheet): bool
    {
        return $this->isTrashed($timesheet);
    }

    /**
     * Check whether the user already has a timesheet for the week, including
     * soft-deleted ones, optionally ignoring one timesheet (the one being updated).
     */
    public function weekIsTaken(int $userId, string $weekStart, ?int $ignoreId = null): bool
    {
        return Timesheet::withTrashed()
            ->where('user_id', $userId)
            ->where('week_start', $weekStart)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();
    }

    /**
     * The validation message for a week that already has a timesheet.
     */
    public function weekTakenMessage(string $weekStart): string
    {
        return "A timesheet already exists for the week starting {$weekStart}. If it was deleted, restore it instead.";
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
     * Check whether the timesheet holds one of the given status keys.
     *
     * @param  array<int, string>  $keys
     */
    private function hasKey(Timesheet $timesheet, array $keys): bool
    {
        $timesheet->loadMissing('status');

        return in_array($timesheet->status?->system_key, $keys, true);
    }
}
