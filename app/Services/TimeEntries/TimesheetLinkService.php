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
     * Link the owner's entries dated within the timesheet's week, unlink any
     * that fall outside it, then refresh the total.
     *
     * Covers time logged before the timesheet existed and a changed week.
     */
    public function syncTimesheet(Timesheet $timesheet): void
    {
        if ($timesheet->user_id === null) {
            return;
        }

        $from = $timesheet->week_start->toDateString();
        $until = $timesheet->week_start->addDays(7)->toDateString();

        TimeEntry::query()
            ->where('timesheet_id', $timesheet->id)
            ->where(fn ($query) => $query
                ->where('entry_date', '<', $from)
                ->orWhere('entry_date', '>=', $until))
            ->update(['timesheet_id' => null]);

        TimeEntry::query()
            ->where('user_id', $timesheet->user_id)
            ->where('entry_date', '>=', $from)
            ->where('entry_date', '<', $until)
            ->where(fn ($query) => $query
                ->whereNull('timesheet_id')
                ->orWhere('timesheet_id', '!=', $timesheet->id))
            ->update(['timesheet_id' => $timesheet->id]);

        $this->recalculate($timesheet->id);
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
