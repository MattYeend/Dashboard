<?php

declare(strict_types=1);

namespace App\Services\TimeEntries;

use App\Actions\CreateResource;
use App\Models\Log;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreatorService
{
    /**
     * Inject the required services into the creator service.
     */
    public function __construct(
        protected readonly DataPreparationService $dataPreparation,
        protected readonly AuditLogService $auditLogService,
        protected readonly CreateResource $createResource,
        protected readonly TimeableTypeRegistryService $timeableRegistry,
        protected readonly TimeEntryLimitService $limitService,
        protected readonly TimesheetLinkService $timesheetLink,
    ) {}

    /**
     * Create a new time entry for the creating user.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ModelNotFoundException
     * @throws ValidationException
     */
    public function create(array $data, int $createdBy): TimeEntry
    {
        $actor = User::findOrFail($createdBy);

        return $this->createResource->handle(
            $data,
            function (array $data) use ($createdBy, $actor): TimeEntry {
                return DB::transaction(function () use ($data, $createdBy, $actor): TimeEntry {
                    $entryData = $this->dataPreparation->prepareForCreation($data);

                    $this->limitService->lockUser($createdBy);

                    $timeable = $this->timeableRegistry->resolveVisible(
                        $entryData['timeable_type'],
                        $entryData['timeable_id'],
                        $actor,
                    );
                    $entryData['timeable_type'] = $timeable->getMorphClass();

                    $this->limitService->assertWithinDailyLimit(
                        $createdBy,
                        $entryData['entry_date'],
                        $entryData['duration_minutes'],
                    );

                    $timesheet = $this->timesheetLink->forUserAndDate($createdBy, $entryData['entry_date']);
                    $this->timesheetLink->assertOpen($timesheet);

                    $newTimeEntry = new TimeEntry($entryData);

                    $newTimeEntry->forceFill([
                        'user_id' => $createdBy,
                        'timesheet_id' => $timesheet?->id,
                        'created_by' => $createdBy,
                    ])->save();

                    $this->timesheetLink->recalculate($newTimeEntry->timesheet_id);

                    $this->auditLogService->record(
                        Log::ACTION_CREATE_TIME_ENTRY,
                        $actor,
                        $newTimeEntry,
                        ['after' => $this->auditLogService->snapshot($newTimeEntry)],
                    );

                    return $newTimeEntry;
                });
            });
    }
}
