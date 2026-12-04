<?php

declare(strict_types=1);

namespace App\Services\TimeEntries;

use App\Models\TimeEntry;
use App\Models\Timesheet;
use App\Services\Timesheets\DataPreparationService as TimesheetDataPreparationService;
use Illuminate\Validation\ValidationException;

class TimesheetLinkService
{
    /**
     * Inject the required services into the timesheet link service.
     */
    public function __construct(
        protected readonly ActiveCheckerService $activeChecker,
        protected readonly TimesheetDataPreparationService $timesheetData,
    ) {}

    /**
     * The user's active timesheet for the week the date falls in, if any.
     */
    public function forUserAndDate(int $userId, string $date): ?Timesheet
    {
        return Timesheet::query()
            ->where('user_id', $userId)
            ->where('week_start', $this->timesheetData->normaliseWeekStart($date))
            ->first();
    }

    /**
     * Refuse to add or move time into a submitted or approved timesheet.
     *
     * @throws ValidationException
     */
    public function assertOpen(?Timesheet $timesheet): void
    {
        if ($this->activeChecker->timesheetIsLocked($timesheet)) {
            throw ValidationException::withMessages([
                'entry_date' => $this->activeChecker->lockedMessage(),
            ]);
        }
    }

    /**
     * Set the timesheet total to the sum of its active entries.
     */
    public function recalculate(?int $timesheetId): void
    {
        if ($timesheetId === null) {
            return;
        }

        $total = (int) TimeEntry::query()
            ->where('timesheet_id', $timesheetId)
            ->sum('duration_minutes');

        Timesheet::query()->whereKey($timesheetId)->update(['total_minutes' => $total]);
    }
}
