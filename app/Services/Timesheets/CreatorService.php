<?php

declare(strict_types=1);

namespace App\Services\Timesheets;

use App\Actions\CreateResource;
use App\Models\Log;
use App\Models\Timesheet;
use App\Models\TimesheetStatus;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\TimeEntries\TimesheetLinkService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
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
        protected readonly ActiveCheckerService $activeChecker,
        protected readonly TimesheetLinkService $timesheetLink,
    ) {}

    /**
     * Create a new draft timesheet for the creating user.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ModelNotFoundException
     * @throws ValidationException
     */
    public function create(array $data, int $createdBy): Timesheet
    {
        $actor = User::findOrFail($createdBy);

        return $this->createResource->handle(
            $data,
            function (array $data) use ($createdBy, $actor): Timesheet {
                $timesheetData = $this->dataPreparation->prepareForCreation($data);

                $this->assertWeekIsFree($createdBy, $timesheetData['week_start']);

                $newTimesheet = new Timesheet($timesheetData);

                $newTimesheet->forceFill([
                    'user_id' => $createdBy,
                    'status_id' => TimesheetStatus::idForKey(TimesheetStatus::KEY_DRAFT),
                    'total_minutes' => 0,
                    'created_by' => $createdBy,
                ]);

                try {
                    $newTimesheet->save();
                } catch (UniqueConstraintViolationException) {
                    throw $this->weekTaken($timesheetData['week_start']);
                }

                // Adopt time already logged for this week.
                $this->timesheetLink->syncTimesheet($newTimesheet);
                $newTimesheet->refresh();

                $this->auditLogService->record(
                    Log::ACTION_CREATE_TIMESHEET,
                    $actor,
                    $newTimesheet,
                    ['after' => $this->auditLogService->snapshot($newTimesheet)],
                );

                return $newTimesheet;
            });
    }

    /**
     * A user has one timesheet per week.
     *
     * @throws ValidationException
     */
    private function assertWeekIsFree(int $userId, string $weekStart): void
    {
        if ($this->activeChecker->weekIsTaken($userId, $weekStart)) {
            throw $this->weekTaken($weekStart);
        }
    }

    /**
     * Build the validation error for a week that already has a timesheet.
     */
    private function weekTaken(string $weekStart): ValidationException
    {
        return ValidationException::withMessages([
            'week_start' => $this->activeChecker->weekTakenMessage($weekStart),
        ]);
    }
}
