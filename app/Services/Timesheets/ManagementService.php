<?php

declare(strict_types=1);

namespace App\Services\Timesheets;

use App\Http\Requests\Timesheets\ImportTimesheetRequest;
use App\Http\Requests\Timesheets\RejectTimesheetRequest;
use App\Http\Requests\Timesheets\SaveTimesheetWeekRequest;
use App\Http\Requests\Timesheets\StoreTimesheetRequest;
use App\Http\Requests\Timesheets\UpdateTimesheetRequest;
use App\Models\Timesheet;
use App\Models\User;
use Carbon\CarbonImmutable;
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
        protected readonly EntrySyncService $entrySync,
        protected readonly TransitionService $transitions,
    ) {}

    /**
     * Create a new draft timesheet for the authenticated user.
     */
    public function store(
        StoreTimesheetRequest $request
    ): Timesheet {
        return $this->creator->create(
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Update an existing timesheet.
     */
    public function update(
        UpdateTimesheetRequest $request,
        Timesheet $timesheet
    ): Timesheet {
        return $this->updater->update(
            $timesheet,
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Save the authenticated user's weekly grid.
     */
    public function saveWeek(
        SaveTimesheetWeekRequest $request,
        CarbonImmutable $weekStart
    ): Timesheet {
        return $this->entrySync->sync(
            $request->user(),
            $weekStart,
            $request->validated('rows', [])
        );
    }

    /**
     * Submit a timesheet for approval.
     */
    public function submit(Timesheet $timesheet, User $actor): Timesheet
    {
        return $this->transitions->submit($timesheet, $actor);
    }

    /**
     * Approve a submitted timesheet.
     */
    public function approve(Timesheet $timesheet, User $actor): Timesheet
    {
        return $this->transitions->approve($timesheet, $actor);
    }

    /**
     * Reject a submitted timesheet with a reason.
     */
    public function reject(RejectTimesheetRequest $request, Timesheet $timesheet): Timesheet
    {
        return $this->transitions->reject(
            $timesheet,
            $request->user(),
            $request->validated('rejection_reason')
        );
    }

    /**
     * Soft delete a timesheet.
     */
    public function destroy(
        Timesheet $timesheet,
        User $actor
    ): void {
        $this->destructor->delete($timesheet, $actor->id);
    }

    /**
     * Restore a soft-deleted timesheet.
     */
    public function restore(
        int $id,
        User $actor
    ): Timesheet {
        $timesheet = Timesheet::withTrashed()->findOrFail($id);

        return $this->restorer->restore($timesheet, $actor->id);
    }

    /**
     * Force delete a timesheet, permanently removing it from the database.
     */
    public function forceDelete(
        int $id,
        User $actor
    ): void {
        $timesheet = Timesheet::withTrashed()->findOrFail($id);

        $this->destructor->forceDelete($timesheet, $actor->id);
    }

    /**
     * Bulk restore timesheets.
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

        $timesheets = Timesheet::onlyTrashed()
            ->whereIn('id', $requestedIds)
            ->get();

        $restored = [];

        foreach ($timesheets as $timesheet) {
            /** @var Timesheet $timesheet */
            $authoriseCallback($timesheet);
            $this->restorer->restore($timesheet, $actor->id);
            $restored[] = $timesheet->id;
        }

        return [
            'restored' => $restored,
            'skipped' => $requestedIds
                ->diff($timesheets->pluck('id'))
                ->values()
                ->all(),
        ];
    }

    /**
     * Bulk soft delete timesheets. Timesheets whose status does not allow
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

        $timesheets = Timesheet::whereIn('id', $requestedIds)->get();

        $deleted = [];

        foreach ($timesheets as $timesheet) {
            /** @var Timesheet $timesheet */
            if (! $this->activeChecker->canBeDeleted($timesheet)) {
                continue;
            }

            $authoriseCallback($timesheet);
            $this->destructor->delete($timesheet, $actor->id);
            $deleted[] = $timesheet->id;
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
     * Import timesheets from an uploaded file.
     *
     * @return array{imported: int, skipped: array<int, array{row: int, reason: string}>}
     */
    public function import(
        ImportTimesheetRequest $request
    ): array {
        return $this->importer->import(
            $request->file('file'),
            $request->user()->id
        );
    }

    /**
     * Export the timesheets the user can see as a CSV download.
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
