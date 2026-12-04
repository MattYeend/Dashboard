<?php

declare(strict_types=1);

namespace App\Services\TimeEntries;

use App\Actions\RestoreResource;
use App\Models\Log;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RestorerService
{
    /**
     * Inject the required services into the restorer service.
     */
    public function __construct(
        protected readonly AuditLogService $auditLogService,
        protected readonly RestoreResource $restoreResource,
        protected readonly ActiveCheckerService $activeChecker,
        protected readonly TimeEntryLimitService $limitService,
        protected readonly TimesheetLinkService $timesheetLink,
    ) {}

    /**
     * Restore a soft-deleted time entry.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     * @throws \Exception
     */
    public function restore(
        TimeEntry $timeEntry,
        int $restoredBy,
        ?User $actor = null
    ): TimeEntry {
        $actor ??= User::findOrFail($restoredBy);

        return DB::transaction(function () use ($timeEntry, $restoredBy, $actor): TimeEntry {
            $timesheet = null;

            if ($timeEntry->user_id !== null) {
                $date = $timeEntry->entry_date->toDateString();

                $this->limitService->lockUser($timeEntry->user_id);
                $this->limitService->assertWithinDailyLimit($timeEntry->user_id, $date, $timeEntry->duration_minutes);

                $timesheet = $this->timesheetLink->forUserAndDate($timeEntry->user_id, $date);
            }

            if ($this->activeChecker->timesheetIsLocked($timesheet)) {
                throw new AuthorizationException($this->activeChecker->lockedMessage());
            }

            $restored = $this->restoreResource->handle(
                $timeEntry,
                function (TimeEntry $timeEntry) use ($actor, $restoredBy, $timesheet): void {
                    $timeEntry->forceFill([
                        'timesheet_id' => $timesheet?->id,
                        'restored_by' => $restoredBy,
                        'restored_at' => now(),
                    ])->save();

                    $this->auditLogService->record(
                        Log::ACTION_RESTORE_TIME_ENTRY,
                        $actor,
                        $timeEntry,
                        ['before' => $this->auditLogService->snapshot($timeEntry)],
                    );
                });

            $this->timesheetLink->recalculate($restored->timesheet_id);

            return $restored;
        });
    }

    /**
     * Restore multiple soft-deleted time entries. An entry that cannot be
     * restored (full day or locked timesheet) is skipped.
     *
     * @param  array<int, int>  $timeEntryIds
     * @return int Number of time entries restored
     *
     * @throws \Exception
     */
    public function restoreMultiple(array $timeEntryIds, int $restoredBy): int
    {
        $count = 0;

        DB::transaction(function () use ($timeEntryIds, $restoredBy, &$count) {
            $actor = User::findOrFail($restoredBy);

            /** @var Collection<int, TimeEntry> $timeEntries */
            $timeEntries = TimeEntry::onlyTrashed()
                ->whereIn('id', $timeEntryIds)
                ->get();

            foreach ($timeEntries as $timeEntry) {
                try {
                    $this->restore($timeEntry, $restoredBy, $actor);
                    $count++;
                } catch (AuthorizationException|ValidationException) {
                    continue;
                }
            }
        });

        return $count;
    }
}
