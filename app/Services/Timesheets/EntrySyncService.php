<?php

declare(strict_types=1);

namespace App\Services\Timesheets;

use App\Models\TimeEntry;
use App\Models\Timesheet;
use App\Models\User;
use App\Services\TimeEntries\CreatorService as TimeEntryCreatorService;
use App\Services\TimeEntries\DeleterService as TimeEntryDeleterService;
use App\Services\TimeEntries\TimeableTypeRegistryService;
use App\Services\TimeEntries\TimeEntryLimitService;
use App\Services\TimeEntries\TimesheetLinkService;
use App\Services\TimeEntries\UpdaterService as TimeEntryUpdaterService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class EntrySyncService
{
    /**
     * Inject the required services into the entry sync service.
     */
    public function __construct(
        protected readonly ActiveCheckerService $activeChecker,
        protected readonly CreatorService $timesheetCreator,
        protected readonly WeekBuilderService $weekBuilder,
        protected readonly TimeableTypeRegistryService $timeableRegistry,
        protected readonly TimeEntryLimitService $limitService,
        protected readonly TimesheetLinkService $timesheetLink,
        protected readonly TimeEntryCreatorService $entryCreator,
        protected readonly TimeEntryUpdaterService $entryUpdater,
        protected readonly TimeEntryDeleterService $entryDeleter,
    ) {}

    /**
     * Save the grid for the actor's own week, creating the timesheet if needed.
     *
     * Only changed cells are written, through the time entry services, so the
     * daily limit, locking, visibility and audit log rules all still apply.
     * Any failure rolls the whole save back.
     *
     * @param  array<int, array{type: string, id: int|string, cells: array<string, int|string|null>}>  $rows
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function sync(User $actor, CarbonImmutable $weekStart, array $rows): Timesheet
    {
        return DB::transaction(function () use ($actor, $weekStart, $rows): Timesheet {
            // Must be the first read in the transaction.
            $this->limitService->lockUser($actor->id);

            $timesheet = $this->openTimesheet($actor, $weekStart);
            $changes = $this->changes($actor, $weekStart, $rows);

            // Free up time before adding it, so moving hours between rows on a
            // full day does not trip the 24 hour limit part way through.
            foreach ($changes['delete'] as $entry) {
                Gate::forUser($actor)->authorize('delete', $entry);
                $this->entryDeleter->delete($entry, $actor->id, $actor);
            }

            usort($changes['update'], fn (array $a, array $b): int => $a['delta'] <=> $b['delta']);

            foreach ($changes['update'] as $change) {
                Gate::forUser($actor)->authorize('update', $change['entry']);
                $this->entryUpdater->update($change['entry'], ['duration_minutes' => $change['minutes']], $actor->id);
            }

            foreach ($changes['create'] as $data) {
                Gate::forUser($actor)->authorize('create', TimeEntry::class);
                $this->entryCreator->create($data, $actor->id);
            }

            $this->timesheetLink->recalculate($timesheet->id);

            return $timesheet->refresh();
        }, 3);
    }

    /**
     * Find or create the actor's timesheet and make sure it can be edited.
     *
     * The owner is always the actor, so nobody can write to another user's
     * week, including a super admin who bypasses the policies.
     *
     * @throws ValidationException
     */
    private function openTimesheet(User $actor, CarbonImmutable $weekStart): Timesheet
    {
        $timesheet = Timesheet::query()
            ->where('user_id', $actor->id)
            ->where('week_start', $weekStart->toDateString())
            ->lockForUpdate()
            ->first();

        if ($timesheet === null) {
            return $this->timesheetCreator->create(['week_start' => $weekStart->toDateString()], $actor->id);
        }

        if (! $this->activeChecker->canBeModified($timesheet)) {
            $this->fail('This timesheet can no longer be edited.');
        }

        $this->timesheetLink->syncTimesheet($timesheet);

        return $timesheet;
    }

    /**
     * Compare the submitted cells with the stored entries.
     *
     * @param  array<int, array{type: string, id: int|string, cells: array<string, int|string|null>}>  $rows
     * @return array{delete: array<int, TimeEntry>, update: array<int, array{entry: TimeEntry, minutes: int, delta: int}>, create: array<int, array<string, mixed>>}
     *
     * @throws ValidationException
     */
    private function changes(User $actor, CarbonImmutable $weekStart, array $rows): array
    {
        $days = $this->weekBuilder->days($weekStart);
        $existing = $this->weekBuilder->entries($actor->id, $weekStart)->groupBy(
            fn (TimeEntry $entry): string => $entry->timeable_type.':'.$entry->timeable_id.':'.$entry->entry_date->toDateString()
        );
        $changes = ['delete' => [], 'update' => [], 'create' => []];
        $seen = [];

        foreach ($rows as $row) {
            $morphClass = $this->timeableRegistry->morphClassFor($row['type']);
            $rowKey = $morphClass.':'.(int) $row['id'];

            if ($morphClass === null || isset($seen[$rowKey])) {
                $this->fail('Each work item can only appear once, and must be a task, project or ticket.');
            }

            $seen[$rowKey] = true;

            foreach ($row['cells'] as $date => $value) {
                if (! in_array($date, $days, true)) {
                    $this->fail('A date is outside this week.');
                }

                $minutes = (int) ($value ?? 0);
                $entries = $existing->get($rowKey.':'.$date);
                $current = (int) ($entries?->sum('duration_minutes') ?? 0);

                if ($minutes === $current) {
                    continue;
                }

                if ($entries !== null && $entries->count() > 1) {
                    $this->fail("There are several entries for one work item on {$date}. Edit them under Time Entries.");
                }

                $entry = $entries?->first();

                if ($entry === null) {
                    $changes['create'][] = [
                        'timeable_type' => $row['type'],
                        'timeable_id' => (int) $row['id'],
                        'entry_date' => $date,
                        'duration_minutes' => $minutes,
                    ];
                } elseif ($minutes === 0) {
                    $changes['delete'][] = $entry;
                } else {
                    $changes['update'][] = ['entry' => $entry, 'minutes' => $minutes, 'delta' => $minutes - $current];
                }
            }
        }

        return $changes;
    }

    /**
     * Reject the save with a message against the grid.
     *
     * @throws ValidationException
     */
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['rows' => $message]);
    }
}
