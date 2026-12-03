<?php

declare(strict_types=1);

namespace App\Services\Timesheets;

use App\Actions\DeleteResource;
use App\Models\Log;
use App\Models\Timesheet;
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
    ) {}

    /**
     * Soft delete a timesheet.
     *
     * @throws AuthorizationException
     * @throws \Exception
     */
    public function delete(Timesheet $timesheet, int $deletedBy, ?User $actor = null): bool
    {
        $this->assertDeletable($timesheet);

        $actor ??= User::findOrFail($deletedBy);

        return $this->deleteResource->handle(
            $timesheet,
            function (Timesheet $timesheet) use ($actor, $deletedBy): void {
                $timesheet->deleted_by = $deletedBy;
                $timesheet->deleted_at = now();
                $timesheet->save();

                $this->auditLogService->record(
                    Log::ACTION_DELETE_TIMESHEET,
                    $actor,
                    $timesheet,
                    ['before' => $this->auditLogService->snapshot($timesheet)],
                );
            });
    }

    /**
     * Force delete a timesheet (permanent deletion).
     *
     * @throws \Exception
     */
    public function forceDelete(Timesheet $timesheet, int $deletedBy): bool
    {
        $actor = User::findOrFail($deletedBy);

        return $this->deleteResource->forceHandle(
            $timesheet,
            function (Timesheet $timesheet) use ($actor): void {
                $this->auditLogService->record(
                    Log::ACTION_FORCE_DELETE_TIMESHEET,
                    $actor,
                    $timesheet,
                    ['before' => $this->auditLogService->snapshot($timesheet)],
                );
            });
    }

    /**
     * Delete multiple timesheets, skipping any whose status does not allow it.
     *
     * @param  array<int, int>  $timesheetIds
     *
     * @throws \Exception
     */
    public function deleteMultiple(array $timesheetIds, int $deletedBy): int
    {
        $count = 0;

        DB::transaction(function () use ($timesheetIds, $deletedBy, &$count) {
            $actor = User::findOrFail($deletedBy);
            $timesheets = Timesheet::whereIn('id', $timesheetIds)->get();

            foreach ($timesheets as $timesheet) {
                if (! $this->activeChecker->canBeDeleted($timesheet)) {
                    continue;
                }

                if ($this->delete($timesheet, $deletedBy, $actor)) {
                    $count++;
                }
            }
        });

        return $count;
    }

    /**
     * Only timesheets in certain statuses can be deleted.
     *
     * @throws AuthorizationException
     */
    private function assertDeletable(Timesheet $timesheet): void
    {
        if (! $this->activeChecker->canBeDeleted($timesheet)) {
            throw new AuthorizationException(
                'Only timesheets in these statuses can be deleted: '
                .$this->activeChecker->describe(ActiveCheckerService::DELETABLE_STATUSES).'.'
            );
        }
    }
}
