<?php

declare(strict_types=1);

namespace App\Services\TimesheetStatuses;

use App\Actions\DeleteResource;
use App\Models\Log;
use App\Models\TimesheetStatus;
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
     * Soft delete a timesheet status.
     *
     * @throws AuthorizationException
     * @throws \Exception
     */
    public function delete(TimesheetStatus $timesheetStatus, int $deletedBy, ?User $actor = null): bool
    {
        $this->assertNotSystem($timesheetStatus);

        $actor ??= User::findOrFail($deletedBy);

        return $this->deleteResource->handle(
            $timesheetStatus,
            function (TimesheetStatus $timesheetStatus) use ($actor, $deletedBy): void {
                $timesheetStatus->deleted_by = $deletedBy;
                $timesheetStatus->deleted_at = now();
                $timesheetStatus->save();

                $this->auditLogService->record(
                    Log::ACTION_DELETE_TIMESHEET_STATUS,
                    $actor,
                    $timesheetStatus,
                    ['before' => $this->auditLogService->snapshot($timesheetStatus)],
                );
            });
    }

    /**
     * Force delete a timesheet status (permanent deletion).
     *
     * @throws AuthorizationException
     * @throws \Exception
     */
    public function forceDelete(TimesheetStatus $timesheetStatus, int $deletedBy): bool
    {
        $this->assertNotSystem($timesheetStatus);

        $actor = User::findOrFail($deletedBy);

        return $this->deleteResource->forceHandle(
            $timesheetStatus,
            function (TimesheetStatus $timesheetStatus) use ($actor): void {
                $this->auditLogService->record(
                    Log::ACTION_FORCE_DELETE_TIMESHEET_STATUS,
                    $actor,
                    $timesheetStatus,
                    ['before' => $this->auditLogService->snapshot($timesheetStatus)],
                );
            });
    }

    /**
     * Delete multiple timesheet statuses, skipping system statuses.
     *
     * @param  array<int, int>  $timesheetStatusIds
     *
     * @throws \Exception
     */
    public function deleteMultiple(array $timesheetStatusIds, int $deletedBy): int
    {
        $count = 0;

        DB::transaction(function () use ($timesheetStatusIds, $deletedBy, &$count) {
            $actor = User::findOrFail($deletedBy);
            $timesheetStatuses = TimesheetStatus::whereIn('id', $timesheetStatusIds)->get();

            foreach ($timesheetStatuses as $timesheetStatus) {
                if ($timesheetStatus->isSystem()) {
                    continue;
                }

                if ($this->delete($timesheetStatus, $deletedBy, $actor)) {
                    $count++;
                }
            }
        });

        return $count;
    }

    /**
     * System statuses drive workflow code and can never be removed.
     *
     * @throws AuthorizationException
     */
    private function assertNotSystem(TimesheetStatus $timesheetStatus): void
    {
        if ($this->activeChecker->isSystem($timesheetStatus)) {
            throw new AuthorizationException('System statuses cannot be deleted.');
        }
    }
}
