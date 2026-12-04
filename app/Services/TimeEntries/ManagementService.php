<?php

declare(strict_types=1);

namespace App\Services\TimeEntries;

use App\Http\Requests\TimeEntries\ImportTimeEntryRequest;
use App\Http\Requests\TimeEntries\StoreTimeEntryRequest;
use App\Http\Requests\TimeEntries\UpdateTimeEntryRequest;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManagementService
{
    /**
     * Inject the required services into the management service.
     */
    public function __construct(
        protected readonly CreatorService $creator,
        protected readonly UpdaterService $updater,
        protected readonly DeleterService $destructor,
        protected readonly RestorerService $restorer,
        protected readonly ImporterService $importer,
        protected readonly ExporterService $exporter,
        protected readonly ActiveCheckerService $activeChecker,
        protected readonly TimeEntryLimitService $limits,
    ) {}

    /**
     * Create a new time entry for the authenticated user.
     */
    public function store(
        StoreTimeEntryRequest $request
    ): TimeEntry {
        $userId = (int) $request->user()->id;
        $validated = $request->validated();

        return DB::transaction(function () use ($validated, $userId): TimeEntry {
            // Must be the first read in the transaction.
            $this->limits->lockUser($userId);

            $this->limits->assertWithinDailyLimit(
                $userId,
                Carbon::parse($validated['entry_date'])->toDateString(),
                (int) $validated['duration_minutes'],
            );

            return $this->creator->create($validated, $userId);
        }, 3);
    }

    /**
     * Update an existing time entry.
     */
    public function update(
        UpdateTimeEntryRequest $request,
        TimeEntry $timeEntry
    ): TimeEntry {
        $validated = $request->validated();
        $actorId = (int) $request->user()->id;

        return DB::transaction(function () use ($timeEntry, $validated, $actorId): TimeEntry {
            $this->limits->lockUser((int) $timeEntry->user_id);

            $timeEntry->refresh();

            if (array_key_exists('entry_date', $validated) || array_key_exists('duration_minutes', $validated)) {
                $this->limits->assertWithinDailyLimit(
                    (int) $timeEntry->user_id,
                    Carbon::parse($validated['entry_date'] ?? $timeEntry->entry_date)->toDateString(),
                    (int) ($validated['duration_minutes'] ?? $timeEntry->duration_minutes),
                    $timeEntry->id,
                );
            }

            return $this->updater->update($timeEntry, $validated, $actorId);
        }, 3);
    }

    /**
     * Soft delete a time entry.
     */
    public function destroy(
        TimeEntry $timeEntry,
        User $actor
    ): void {
        $this->destructor->delete($timeEntry, $actor->id);
    }

    /**
     * Restore a soft-deleted time entry.
     */
    public function restore(
        int $id,
        User $actor
    ): TimeEntry {
        $timeEntry = TimeEntry::withTrashed()->findOrFail($id);

        return $this->restoreWithinDailyLimit($timeEntry, (int) $actor->id);
    }

    /**
     * Force delete a time entry, permanently removing it from the database.
     */
    public function forceDelete(
        int $id,
        User $actor
    ): void {
        $timeEntry = TimeEntry::withTrashed()->findOrFail($id);

        $this->destructor->forceDelete($timeEntry, $actor->id);
    }

    /**
     * Bulk restore time entries.
     *
     * @param  array<int, int>  $ids
     * @return array{restored: array<int, int>, skipped: array<int, int>}
     */
    public function bulkRestore(
        array $ids,
        User $actor,
        callable $authoriseCallback
    ): array {
        $requestedIds = collect($ids)->unique()->values();

        $timeEntries = TimeEntry::onlyTrashed()
            ->whereIn('id', $requestedIds)
            ->get();

        $restored = [];

        foreach ($timeEntries as $timeEntry) {
            /** @var TimeEntry $timeEntry */
            $authoriseCallback($timeEntry);

            try {
                $this->restoreWithinDailyLimit($timeEntry, (int) $actor->id);
            } catch (ValidationException) {
                // The owner's day is full, so this entry stays deleted and is reported as skipped.
                continue;
            }

            $restored[] = $timeEntry->id;
        }

        return [
            'restored' => $restored,
            'skipped' => $requestedIds
                ->diff($restored)
                ->values()
                ->all(),
        ];
    }

    /**
     * Bulk soft delete time entries. Entries whose timesheet does not allow
     * deletion are skipped.
     *
     * @param  array<int, int>  $ids
     * @return array{deleted: array<int, int>, skipped: array<int, int>}
     */
    public function bulkDelete(
        array $ids,
        User $actor,
        callable $authoriseCallback
    ): array {
        $requestedIds = collect($ids)->unique()->values();

        $timeEntries = TimeEntry::whereIn('id', $requestedIds)->get();

        $deleted = [];

        foreach ($timeEntries as $timeEntry) {
            /** @var TimeEntry $timeEntry */
            if (! $this->activeChecker->canBeDeleted($timeEntry)) {
                continue;
            }

            $authoriseCallback($timeEntry);
            $this->destructor->delete($timeEntry, $actor->id);
            $deleted[] = $timeEntry->id;
        }

        return [
            'deleted' => $deleted,
            'skipped' => $requestedIds
                ->diff($deleted)
                ->values()
                ->all(),
        ];
    }

    /**
     * Import time entries from an uploaded file.
     *
     * @return array{imported: int, skipped: array<int, array{row: int, reason: string}>}
     */
    public function import(
        ImportTimeEntryRequest $request
    ): array {
        return $this->importer->import(
            $request->file('file'),
            $request->user()->id
        );
    }

    /**
     * Export the time entries the user can see as a CSV download.
     *
     * @param  array<string, mixed>  $filters
     */
    public function export(User $actor, array $filters): StreamedResponse
    {
        return $this->exporter->export($actor, $filters);
    }

    /**
     * Expose the importer service for controller-level import actions
     * (preview/commit) that operate outside the request-driven import().
     */
    public function importer(): ImporterService
    {
        return $this->importer;
    }

    /**
     * Restore an entry, refusing it if the owner's day would exceed 24 hours.
     *
     * @throws ValidationException
     */
    private function restoreWithinDailyLimit(TimeEntry $timeEntry, int $actorId): TimeEntry
    {
        return DB::transaction(function () use ($timeEntry, $actorId): TimeEntry {
            $this->limits->lockUser((int) $timeEntry->user_id);

            $timeEntry->refresh();

            $this->limits->assertWithinDailyLimit(
                (int) $timeEntry->user_id,
                Carbon::parse($timeEntry->entry_date)->toDateString(),
                (int) $timeEntry->duration_minutes,
            );

            return $this->restorer->restore($timeEntry, $actorId);
        }, 3);
    }
}
