<?php

declare(strict_types=1);

namespace App\Services\Timesheets;

use App\Actions\UpdateResource;
use App\Models\Log;
use App\Models\Timesheet;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\TimeEntries\TimesheetLinkService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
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
        protected readonly TimesheetLinkService $timesheetLink,
    ) {}

    /**
     * Update an existing timesheet.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     * @throws \Exception
     */
    public function update(
        Timesheet $timesheet,
        array $data,
        int $updatedBy
    ): Timesheet {
        $actor = User::findOrFail($updatedBy);
        $timesheetData = $this->dataPreparation->prepareForUpdate($data);

        try {
            return DB::transaction(function () use ($timesheet, $timesheetData, $actor, $updatedBy): Timesheet {
                $timesheet = Timesheet::query()
                    ->whereKey($timesheet->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->assertEditable($timesheet);
                $this->assertWeekIsFree($timesheet, $timesheetData);

                $before = $this->auditLogService->snapshot($timesheet);

                return $this->updateResource->handle(
                    $timesheet,
                    $timesheetData,
                    function (Timesheet $timesheet) use ($actor, $before, $updatedBy): void {
                        $timesheet->forceFill([
                            'updated_by' => $updatedBy,
                        ])->save();

                        // The week may have changed, so relink its entries.
                        $this->timesheetLink->syncTimesheet($timesheet);

                        $fresh = $timesheet->fresh();

                        $this->auditLogService->record(
                            Log::ACTION_UPDATE_TIMESHEET,
                            $actor,
                            $fresh,
                            [
                                'before' => $before,
                                'after' => $this->auditLogService->snapshot($fresh),
                            ],
                        );
                    });
            });
        } catch (UniqueConstraintViolationException $exception) {
            // The transaction has already rolled back. Two requests racing for the
            // same week reach the database constraint, so report it as a validation error.
            if (! array_key_exists('week_start', $timesheetData)) {
                throw $exception;
            }

            throw $this->weekTaken($timesheetData['week_start']);
        }
    }

    /**
     * Only timesheets in certain statuses can be edited.
     *
     * @throws AuthorizationException
     */
    private function assertEditable(Timesheet $timesheet): void
    {
        if ($timesheet->trashed() || ! $this->activeChecker->isEditable($timesheet)) {
            throw new AuthorizationException(
                'Only timesheets in these statuses can be edited: '
                .$this->activeChecker->describe(ActiveCheckerService::EDITABLE_STATUSES).'.'
            );
        }
    }

    /**
     * A changed week must not already have a timesheet for the same user.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function assertWeekIsFree(Timesheet $timesheet, array $data): void
    {
        if (! array_key_exists('week_start', $data) || $timesheet->user_id === null) {
            return;
        }

        if ($data['week_start'] === $timesheet->week_start->toDateString()) {
            return;
        }

        if ($this->activeChecker->weekIsTaken($timesheet->user_id, $data['week_start'], $timesheet->id)) {
            throw $this->weekTaken($data['week_start']);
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
