<?php

declare(strict_types=1);

namespace App\Services\TimesheetStatuses;

use App\Actions\CreateResource;
use App\Models\Log;
use App\Models\TimesheetStatus;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class CreatorService
{
    /**
     * Inject the required services into the creator service.
     */
    public function __construct(
        protected readonly DataPreparationService $dataPreparation,
        protected readonly AuditLogService $auditLogService,
        protected readonly CreateResource $createResource,
    ) {}

    /**
     * Create a new timesheet status.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ModelNotFoundException
     */
    public function create(array $data, int $createdBy): TimesheetStatus
    {
        $actor = User::findOrFail($createdBy);

        return $this->createResource->handle(
            $data,
            function (array $data) use ($createdBy, $actor): TimesheetStatus {
                $timesheetStatusData = $this->dataPreparation->prepareForCreation($data);

                $newTimesheetStatus = TimesheetStatus::create($timesheetStatusData);

                $newTimesheetStatus->forceFill([
                    'created_by' => $createdBy,
                ])->save();

                $this->auditLogService->record(
                    Log::ACTION_CREATE_TIMESHEET_STATUS,
                    $actor,
                    $newTimesheetStatus,
                    ['after' => $this->auditLogService->snapshot($newTimesheetStatus)],
                );

                return $newTimesheetStatus;
            });
    }
}
