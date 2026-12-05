<?php

declare(strict_types=1);

namespace App\Services\TimeEntries;

use App\Actions\DeleteResource;
use App\Models\Log;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class DeleterService
{
    /**
     * Inject the required services into the deleter service.
     */
    public function __construct(
        protected readonly AuditLogService $auditLogService,
        protected readonly DeleteResource $deleteResource,
        protected readonly ActiveCheckerService $activeChecker,
        protected readonly TimesheetLinkService $timesheetLink,
        protected readonly TimeEntryLimitService $limitService,
    ) {}

    /**
     * Soft delete a time entry.
     *
     * The owner is locked and the timesheet re-read, so a delete cannot slip
     * in while that timesheet is being submitted.
     *
     * @throws AuthorizationException
     * @throws \Exception
     */
    public function delete(TimeEntry $timeEntry, int $deletedBy, ?User $actor = null): bool
    {
        $actor ??= User::findOrFail($deletedBy);

        return DB::transaction(function () use ($timeEntry, $deletedBy, $actor): bool {
            if ($timeEntry->user_id !== null) {
                $this->limitService->lockUser($timeEntry->user_id);
            }

            $timeEntry->unsetRelation('timesheet');
            $this->assertDeletable($timeEntry);

            $deleted = $this->deleteResource->handle(
                $timeEntry,
                function (TimeEntry $timeEntry) use ($actor, $deletedBy): void {
                    $timeEntry->deleted_by = $deletedBy;
                    $timeEntry->deleted_at = now();
                    $timeEntry->save();

                    $this->auditLogService->record(
                        Log::ACTION_DELETE_TIME_ENTRY,
                        $actor,
                        $timeEntry,
                        ['before' => $this->auditLogService->snapshot($timeEntry)],
                    );
                });

            $this->timesheetLink->recalculate($timeEntry->timesheet_id);

            return $deleted;
        });
    }

    /**
     * Force delete a time entry (permanent deletion).
     *
     * Only an entry that is already soft-deleted can be force deleted.
     *
     * @throws AuthorizationException
     * @throws \Exception
     */
    public function forceDelete(TimeEntry $timeEntry, int $deletedBy): bool
    {
        if (! $this->activeChecker->canBeForceDeleted($timeEntry)) {
            throw new AuthorizationException('Only deleted time entries can be permanently removed.');
        }

        $actor = User::findOrFail($deletedBy);

        return $this->deleteResource->forceHandle(
            $timeEntry,
            function (TimeEntry $timeEntry) use ($actor): void {
                $this->auditLogService->record(
                    Log::ACTION_FORCE_DELETE_TIME_ENTRY,
                    $actor,
                    $timeEntry,
                    ['before' => $this->auditLogService->snapshot($timeEntry)],
                );
            });
    }

    /**
     * Delete multiple time entries, skipping any whose timesheet does not allow it.
     *
     * @param  array<int, int>  $timeEntryIds
     *
     * @throws \Exception
     */
    public function deleteMultiple(array $timeEntryIds, int $deletedBy): int
    {
        $count = 0;

        DB::transaction(function () use ($timeEntryIds, $deletedBy, &$count) {
            $actor = User::findOrFail($deletedBy);
            $timeEntries = TimeEntry::whereIn('id', $timeEntryIds)->get();

            foreach ($timeEntries as $timeEntry) {
                if (! $this->activeChecker->canBeDeleted($timeEntry)) {
                    continue;
                }

                if ($this->delete($timeEntry, $deletedBy, $actor)) {
                    $count++;
                }
            }
        });

        return $count;
    }

    /**
     * Only entries in an open timesheet can be deleted.
     *
     * @throws AuthorizationException
     */
    private function assertDeletable(TimeEntry $timeEntry): void
    {
        if (! $this->activeChecker->canBeDeleted($timeEntry)) {
            throw new AuthorizationException(
                $this->activeChecker->isTrashed($timeEntry)
                    ? 'This time entry has already been deleted.'
                    : $this->activeChecker->lockedMessage()
            );
        }
    }
}
