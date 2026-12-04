<?php

declare(strict_types=1);

namespace App\Services\TimeEntries;

use App\Http\Requests\TimeEntries\ImportTimeEntryRequest;
use App\Http\Requests\TimeEntries\StoreTimeEntryRequest;
use App\Http\Requests\TimeEntries\UpdateTimeEntryRequest;
use App\Models\TimeEntry;
use App\Models\User;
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
    ) {}

    /**
     * Create a new time entry for the authenticated user.
     */
    public function store(
        StoreTimeEntryRequest $request
    ): TimeEntry {
        return $this->creator->create(
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Update an existing time entry.
     */
    public function update(
        UpdateTimeEntryRequest $request,
        TimeEntry $timeEntry
    ): TimeEntry {
        return $this->updater->update(
            $timeEntry,
            $request->validated(),
            $request->user()->id
        );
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

        return $this->restorer->restore($timeEntry, $actor->id);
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
            $this->restorer->restore($timeEntry, $actor->id);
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
}
