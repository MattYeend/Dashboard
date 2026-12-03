<?php

declare(strict_types=1);

namespace App\Services\Timesheets;

use App\Actions\RestoreResource;
use App\Models\Log;
use App\Models\Timesheet;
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
     * Restore a soft-deleted timesheet.
     *
     * No other timesheet can exist for the same user and week, because the
     * week check and the unique index both include soft-deleted rows.
     *
     * @throws \Exception
     */
    public function restore(
        Timesheet $timesheet,
        int $restoredBy,
        ?User $actor = null
    ): Timesheet {
        $actor ??= User::findOrFail($restoredBy);

        return $this->restoreResource->handle(
            $timesheet,
            function (Timesheet $timesheet) use ($actor, $restoredBy): void {
                $timesheet->restored_by = $restoredBy;
                $timesheet->restored_at = now();
                $timesheet->save();

                $this->auditLogService->record(
                    Log::ACTION_RESTORE_TIMESHEET,
                    $actor,
                    $timesheet,
                    ['before' => $this->auditLogService->snapshot($timesheet)],
                );
            });
    }

    /**
     * Restore multiple soft-deleted timesheets.
     *
     * @param  array<int, int>  $timesheetIds
     * @return int Number of timesheets restored
     *
     * @throws \Exception
     */
    public function restoreMultiple(array $timesheetIds, int $restoredBy): int
    {
        $count = 0;

        DB::transaction(function () use ($timesheetIds, $restoredBy, &$count) {
            $actor = User::findOrFail($restoredBy);

            /** @var Collection<int, Timesheet> $timesheets */
            $timesheets = Timesheet::withTrashed()
                ->whereIn('id', $timesheetIds)
                ->get();

            foreach ($timesheets as $timesheet) {
                if ($timesheet->trashed()) {
                    $this->restore($timesheet, $restoredBy, $actor);
                    $count++;
                }
            }
        });

        return $count;
    }
}
