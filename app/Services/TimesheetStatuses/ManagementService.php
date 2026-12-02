<?php

declare(strict_types=1);

namespace App\Services\TimesheetStatuses;

use App\Http\Requests\TimesheetStatuses\ImportTimesheetStatusRequest;
use App\Http\Requests\TimesheetStatuses\StoreTimesheetStatusRequest;
use App\Http\Requests\TimesheetStatuses\UpdateTimesheetStatusRequest;
use App\Models\TimesheetStatus;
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
    ) {}

    /**
     * Create a new timesheet status.
     */
    public function store(
        StoreTimesheetStatusRequest $request
    ): TimesheetStatus {
        return $this->creator->create(
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Update an existing timesheet status.
     */
    public function update(
        UpdateTimesheetStatusRequest $request,
        TimesheetStatus $timesheetStatus
    ): TimesheetStatus {
        return $this->updater->update(
            $timesheetStatus,
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Soft delete a timesheet status.
     */
    public function destroy(
        TimesheetStatus $timesheetStatus,
        User $actor
    ): void {
        $this->destructor->delete($timesheetStatus, $actor->id);
    }

    /**
     * Restore a soft-deleted timesheet status.
     */
    public function restore(
        int $id,
        User $actor
    ): TimesheetStatus {
        $timesheetStatus = TimesheetStatus::withTrashed()->findOrFail($id);

        return $this->restorer->restore($timesheetStatus, $actor->id);
    }

    /**
     * Force delete a timesheet status, permanently removing it from the database.
     */
    public function forceDelete(
        int $id,
        User $actor
    ): void {
        $timesheetStatus = TimesheetStatus::withTrashed()->findOrFail($id);

        $this->destructor->forceDelete($timesheetStatus, $actor->id);
    }

    /**
     * Bulk restore timesheet statuses.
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

        $timesheetStatuses = TimesheetStatus::onlyTrashed()
            ->whereIn('id', $requestedIds)
            ->get();

        $restored = [];

        foreach ($timesheetStatuses as $timesheetStatus) {
            /** @var TimesheetStatus $timesheetStatus */
            $authoriseCallback($timesheetStatus);
            $this->restorer->restore($timesheetStatus, $actor->id);
            $restored[] = $timesheetStatus->id;
        }

        return [
            'restored' => $restored,
            'skipped' => $requestedIds
                ->diff($timesheetStatuses->pluck('id'))
                ->values()
                ->all(),
        ];
    }

    /**
     * Bulk soft delete timesheet statuses. System statuses are skipped.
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

        $timesheetStatuses = TimesheetStatus::whereIn('id', $requestedIds)->get();

        $deleted = [];

        foreach ($timesheetStatuses as $timesheetStatus) {
            /** @var TimesheetStatus $timesheetStatus */
            if ($timesheetStatus->isSystem()) {
                continue;
            }

            $authoriseCallback($timesheetStatus);
            $this->destructor->delete($timesheetStatus, $actor->id);
            $deleted[] = $timesheetStatus->id;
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
     * Import timesheet statuses from an uploaded file.
     *
     * @return array{imported: int, skipped: array<int, array{row: int, reason: string}>}
     */
    public function import(
        ImportTimesheetStatusRequest $request
    ): array {
        return $this->importer->import(
            $request->file('file'),
            $request->user()->id
        );
    }

    /**
     * Export timesheet statuses matching the given filters as a CSV download.
     *
     * @param  array<string, mixed>  $filters
     */
    public function export(array $filters): StreamedResponse
    {
        return $this->exporter->export($filters);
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
