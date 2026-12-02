<?php

declare(strict_types=1);

namespace App\Services\TimesheetStatuses;

use App\Actions\RestoreResource;
use App\Models\Log;
use App\Models\TimesheetStatus;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class RestorerService
{
    /**
     * Inject the required services into the restorer service.
     */
    public function __construct(
        protected readonly AuditLogService $auditLogService,
        protected readonly RestoreResource $restoreResource,
    ) {}

    /**
     * Restore a soft-deleted timesheet status.
     *
     * @throws \Exception
     */
    public function restore(
        TimesheetStatus $timesheetStatus,
        int $restoredBy,
        ?User $actor = null
    ): TimesheetStatus {
        $actor ??= User::findOrFail($restoredBy);

        return $this->restoreResource->handle(
            $timesheetStatus,
            function (TimesheetStatus $timesheetStatus) use ($actor, $restoredBy): void {
                $timesheetStatus->restored_by = $restoredBy;
                $timesheetStatus->restored_at = now();
                $timesheetStatus->save();

                $this->auditLogService->record(
                    Log::ACTION_RESTORE_TIMESHEET_STATUS,
                    $actor,
                    $timesheetStatus,
                    ['before' => $this->auditLogService->snapshot($timesheetStatus)],
                );
            });
    }

    /**
     * Restore multiple soft-deleted timesheet statuses.
     *
     * @param  array<int, int>  $timesheetStatusIds
     * @return int Number of timesheet statuses restored
     *
     * @throws \Exception
     */
    public function restoreMultiple(array $timesheetStatusIds, int $restoredBy): int
    {
        $count = 0;

        DB::transaction(function () use ($timesheetStatusIds, $restoredBy, &$count) {
            $actor = User::findOrFail($restoredBy);

            /** @var Collection<int, TimesheetStatus> $timesheetStatuses */
            $timesheetStatuses = TimesheetStatus::withTrashed()
                ->whereIn('id', $timesheetStatusIds)
                ->get();

            foreach ($timesheetStatuses as $timesheetStatus) {
                if ($timesheetStatus->trashed()) {
                    $this->restore($timesheetStatus, $restoredBy, $actor);
                    $count++;
                }
            }
        });

        return $count;
    }
}
