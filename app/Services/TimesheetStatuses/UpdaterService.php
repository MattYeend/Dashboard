<?php

declare(strict_types=1);

namespace App\Services\TimesheetStatuses;

use App\Actions\UpdateResource;
use App\Models\Log;
use App\Models\TimesheetStatus;
use App\Models\User;
use App\Services\AuditLogService;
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
    ) {}

    /**
     * Update an existing timesheet status.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     * @throws \Exception
     */
    public function update(
        TimesheetStatus $timesheetStatus,
        array $data,
        int $updatedBy
    ): TimesheetStatus {
        $actor = User::findOrFail($updatedBy);
        $timesheetStatusData = $this->dataPreparation->prepareForUpdate($data);

        return DB::transaction(function () use ($timesheetStatus, $timesheetStatusData, $actor, $updatedBy): TimesheetStatus {
            $timesheetStatus = TimesheetStatus::query()
                ->whereKey($timesheetStatus->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertTitleUnchangedForSystemStatus($timesheetStatus, $timesheetStatusData);

            $before = $this->auditLogService->snapshot($timesheetStatus);

            return $this->updateResource->handle(
                $timesheetStatus,
                $timesheetStatusData,
                function (TimesheetStatus $timesheetStatus) use ($actor, $before, $updatedBy): void {
                    $timesheetStatus->forceFill([
                        'updated_by' => $updatedBy,
                    ])->save();

                    $fresh = $timesheetStatus->fresh();

                    $this->auditLogService->record(
                        Log::ACTION_UPDATE_TIMESHEET_STATUS,
                        $actor,
                        $fresh,
                        [
                            'before' => $before,
                            'after' => $this->auditLogService->snapshot($fresh),
                        ],
                    );
                });
        });
    }

    /**
     * System statuses keep their title because their system_key drives
     * workflow code. Description and colours may still be changed.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function assertTitleUnchangedForSystemStatus(TimesheetStatus $timesheetStatus, array $data): void
    {
        if (! array_key_exists('title', $data)) {
            return;
        }

        if ($this->activeChecker->canBeRenamed($timesheetStatus)) {
            return;
        }

        if ($data['title'] !== $timesheetStatus->title) {
            throw ValidationException::withMessages([
                'title' => 'The title of a system status cannot be changed.',
            ]);
        }
    }
}
