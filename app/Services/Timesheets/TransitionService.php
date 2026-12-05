<?php

declare(strict_types=1);

namespace App\Services\Timesheets;

use App\Models\Log;
use App\Models\Timesheet;
use App\Models\TimesheetStatus;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\TimeEntries\TimeEntryLimitService;
use App\Services\TimeEntries\TimesheetLinkService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransitionService
{
    /**
     * Allowed transitions. "by_owner" states whether the actor must be the
     * owner (submit) or must not be the owner (approve and reject).
     *
     * @var array<string, array{from: array<int, string>, to: string, by_owner: bool, log: int}>
     */
    private const TRANSITIONS = [
        'submit' => [
            'from' => [TimesheetStatus::KEY_DRAFT, TimesheetStatus::KEY_REJECTED],
            'to' => TimesheetStatus::KEY_SUBMITTED,
            'by_owner' => true,
            'log' => Log::ACTION_SUBMIT_TIMESHEET,
        ],
        'approve' => [
            'from' => [TimesheetStatus::KEY_SUBMITTED],
            'to' => TimesheetStatus::KEY_APPROVED,
            'by_owner' => false,
            'log' => Log::ACTION_APPROVE_TIMESHEET,
        ],
        'reject' => [
            'from' => [TimesheetStatus::KEY_SUBMITTED],
            'to' => TimesheetStatus::KEY_REJECTED,
            'by_owner' => false,
            'log' => Log::ACTION_REJECT_TIMESHEET,
        ],
    ];

    /**
     * Inject the required services into the transition service.
     */
    public function __construct(
        protected readonly AuditLogService $auditLogService,
        protected readonly TimeEntryLimitService $limitService,
        protected readonly TimesheetLinkService $timesheetLink,
    ) {}

    /**
     * Send the actor's own timesheet for approval.
     */
    public function submit(Timesheet $timesheet, User $actor): Timesheet
    {
        return $this->apply('submit', $timesheet, $actor);
    }

    /**
     * Approve another user's submitted timesheet, which locks the week.
     */
    public function approve(Timesheet $timesheet, User $actor): Timesheet
    {
        return $this->apply('approve', $timesheet, $actor);
    }

    /**
     * Return another user's submitted timesheet for correction.
     */
    public function reject(Timesheet $timesheet, User $actor, string $reason): Timesheet
    {
        return $this->apply('reject', $timesheet, $actor, $reason);
    }

    /**
     * Apply a named transition under row locks, so that concurrent requests
     * cannot both succeed and no time can be added while submitting.
     *
     * @throws ValidationException
     */
    private function apply(string $transition, Timesheet $timesheet, User $actor, ?string $reason = null): Timesheet
    {
        $config = self::TRANSITIONS[$transition];

        return DB::transaction(function () use ($config, $transition, $timesheet, $actor, $reason): Timesheet {
            // The same lock the time entry services take. Must be read first.
            $this->limitService->lockUser((int) $timesheet->user_id);

            $locked = Timesheet::query()
                ->with('status')
                ->whereKey($timesheet->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertActor($transition, $config['by_owner'], $locked, $actor);

            if (! in_array($locked->status?->system_key, $config['from'], true)) {
                $this->fail("You cannot {$transition} a timesheet in its current status.");
            }

            $before = $this->auditLogService->snapshot($locked);

            if ($transition === 'submit') {
                $this->timesheetLink->syncTimesheet($locked);
                $locked->refresh();

                if ((int) $locked->total_minutes === 0) {
                    $this->fail('Log some time before submitting the timesheet.');
                }
            }

            $locked->forceFill([
                'status_id' => TimesheetStatus::idForKey($config['to']),
                'updated_by' => $actor->id,
                ...$this->attributes($transition, $actor, $reason),
            ])->save();
            $locked->unsetRelation('status');

            $this->auditLogService->record(
                $config['log'],
                $actor,
                $locked,
                [
                    'before' => $before,
                    'after' => $this->auditLogService->snapshot($locked),
                ],
            );

            return $locked;
        }, 3);
    }

    /**
     * Enforced here as well as in the policy, because super admins bypass
     * policies. Nobody may approve or reject their own timesheet.
     *
     * @throws ValidationException
     */
    private function assertActor(string $transition, bool $byOwner, Timesheet $timesheet, User $actor): void
    {
        if ($timesheet->user_id === null) {
            $this->fail('This timesheet no longer has an owner.');
        }

        if (($timesheet->user_id === $actor->id) !== $byOwner) {
            $this->fail($byOwner
                ? 'Only the owner can submit a timesheet.'
                : "You cannot {$transition} your own timesheet.");
        }
    }

    /**
     * The workflow columns each transition writes.
     *
     * @return array<string, mixed>
     */
    private function attributes(string $transition, User $actor, ?string $reason): array
    {
        return match ($transition) {
            'submit' => [
                'submitted_at' => now(),
                'approved_at' => null,
                'approved_by' => null,
                'rejected_at' => null,
                'rejection_reason' => null,
            ],
            'approve' => [
                'approved_at' => now(),
                'approved_by' => $actor->id,
            ],
            default => [
                'rejected_at' => now(),
                'rejection_reason' => $reason,
            ],
        };
    }

    /**
     * Reject the transition with a message.
     *
     * @throws ValidationException
     */
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['timesheet' => $message]);
    }
}
