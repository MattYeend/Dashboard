<?php

declare(strict_types=1);

namespace App\Services\TimeEntries;

use App\Actions\UpdateResource;
use App\Models\Log;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdaterService
{
    /**
     * Inject the required services into the updater service.
     */
    public function __construct(
        protected readonly DataPreparationService $dataPreparation,
        protected readonly AuditLogService $auditLogService,
        protected readonly UpdateResource $updateResource,
        protected readonly ActiveCheckerService $activeChecker,
        protected readonly TimeableTypeRegistryService $timeableRegistry,
        protected readonly TimeEntryLimitService $limitService,
        protected readonly TimesheetLinkService $timesheetLink,
    ) {}

    /**
     * Update an existing time entry.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     * @throws \Exception
     */
    public function update(
        TimeEntry $timeEntry,
        array $data,
        int $updatedBy
    ): TimeEntry {
        $actor = User::findOrFail($updatedBy);
        $entryData = $this->dataPreparation->prepareForUpdate($data);

        return DB::transaction(function () use ($timeEntry, $entryData, $actor, $updatedBy): TimeEntry {
            if ($timeEntry->user_id !== null) {
                $this->limitService->lockUser($timeEntry->user_id);
            }

            $timeEntry = TimeEntry::query()
                ->whereKey($timeEntry->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertEditable($timeEntry);

            $entryData = $this->resolveTimeable($entryData, $actor);

            $date = $entryData['entry_date'] ?? $timeEntry->entry_date->toDateString();
            $minutes = $entryData['duration_minutes'] ?? $timeEntry->duration_minutes;
            $timesheet = null;

            if ($timeEntry->user_id !== null) {
                $this->limitService->assertWithinDailyLimit($timeEntry->user_id, $date, $minutes, $timeEntry->id);
                $timesheet = $this->timesheetLink->forUserAndDate($timeEntry->user_id, $date);
            }

            $this->timesheetLink->assertOpen($timesheet);

            $before = $this->auditLogService->snapshot($timeEntry);
            $previousTimesheetId = $timeEntry->timesheet_id;

            $updated = $this->updateResource->handle(
                $timeEntry,
                $entryData,
                function (TimeEntry $timeEntry) use ($actor, $before, $updatedBy, $timesheet): void {
                    $timeEntry->forceFill([
                        'timesheet_id' => $timesheet?->id,
                        'updated_by' => $updatedBy,
                    ])->save();

                    $fresh = $timeEntry->fresh();

                    $this->auditLogService->record(
                        Log::ACTION_UPDATE_TIME_ENTRY,
                        $actor,
                        $fresh,
                        [
                            'before' => $before,
                            'after' => $this->auditLogService->snapshot($fresh),
                        ],
                    );
                });

            $affected = array_unique(array_filter(
                [$previousTimesheetId, $timesheet?->id],
                fn (?int $id): bool => $id !== null
            ));

            foreach ($affected as $timesheetId) {
                $this->timesheetLink->recalculate($timesheetId);
            }

            return $updated;
        });
    }

    /**
     * Only entries in an open timesheet can be edited.
     *
     * @throws AuthorizationException
     */
    private function assertEditable(TimeEntry $timeEntry): void
    {
        if ($timeEntry->trashed() || ! $this->activeChecker->isEditable($timeEntry)) {
            throw new AuthorizationException($this->activeChecker->lockedMessage());
        }
    }

    /**
     * Replace a changed work item key with its validated morph class.
     *
     * The type and the id must change together.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function resolveTimeable(array $data, User $actor): array
    {
        $hasType = array_key_exists('timeable_type', $data);
        $hasId = array_key_exists('timeable_id', $data);

        if (! $hasType && ! $hasId) {
            return $data;
        }

        if ($hasType !== $hasId) {
            throw ValidationException::withMessages([
                'timeable_id' => 'The work item type and id must be changed together.',
            ]);
        }

        $timeable = $this->timeableRegistry->resolveVisible($data['timeable_type'], $data['timeable_id'], $actor);
        $data['timeable_type'] = $timeable->getMorphClass();

        return $data;
    }
}
