<?php

declare(strict_types=1);

namespace App\Services\Expenses;

use App\Models\Expense;
use App\Models\ExpenseStatus;
use App\Models\Log;
use App\Models\User;
use App\Notifications\ExpenseDecisionNotification;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransitionService
{
    /**
     * Allowed transitions.
     *
     * @var array<string, array{from: array<int, string>, to: string, log: int, decision: string|null}>
     */
    private const TRANSITIONS = [
        'submit' => [
            'from' => [ExpenseStatus::KEY_DRAFT, ExpenseStatus::KEY_REJECTED],
            'to' => ExpenseStatus::KEY_SUBMITTED,
            'log' => Log::ACTION_SUBMIT_EXPENSE,
            'decision' => null,
        ],
        'approve' => [
            'from' => [ExpenseStatus::KEY_SUBMITTED],
            'to' => ExpenseStatus::KEY_APPROVED,
            'log' => Log::ACTION_APPROVE_EXPENSE,
            'decision' => 'approved',
        ],
        'reject' => [
            'from' => [ExpenseStatus::KEY_SUBMITTED],
            'to' => ExpenseStatus::KEY_REJECTED,
            'log' => Log::ACTION_REJECT_EXPENSE,
            'decision' => 'rejected',
        ],
        'reimburse' => [
            'from' => [ExpenseStatus::KEY_APPROVED],
            'to' => ExpenseStatus::KEY_REIMBURSED,
            'log' => Log::ACTION_REIMBURSE_EXPENSE,
            'decision' => 'reimbursed',
        ],
    ];

    /**
     * Inject the required services into the transition service.
     */
    public function __construct(
        protected readonly ReceiptCheckService $receipts,
        protected readonly AuditLogService $auditLogService,
    ) {}

    /**
     * Send the actor's own expense for approval.
     */
    public function submit(
        Expense $expense,
        User $actor
    ): Expense {
        return $this->apply('submit', $expense, $actor);
    }

    /**
     * Approve another user's submitted expense.
     */
    public function approve(
        Expense $expense,
        User $actor
    ): Expense {
        return $this->apply('approve', $expense, $actor);
    }

    /**
     * Return another user's submitted expense with a reason.
     */
    public function reject(
        Expense $expense,
        User $actor,
        string $reason
    ): Expense {
        return $this->apply('reject', $expense, $actor, $reason);
    }

    /**
     * Mark an approved expense as paid back to the claimant.
     */
    public function reimburse(
        Expense $expense,
        User $actor
    ): Expense {
        return $this->apply('reimburse', $expense, $actor);
    }

    /**
     * The workflow buttons the actor may use on this expense right now.
     *
     * @return array{submit: bool, approve: bool, reject: bool, reimburse: bool}
     */
    public function availableActions(
        Expense $expense,
        User $actor
    ): array {
        $expense->loadMissing('status');

        $allowed = fn (string $transition): bool => $actor->can($transition, $expense)
            && $this->violation($transition, $expense, $actor) === null;

        return [
            'submit' => $allowed('submit'),
            'approve' => $allowed('approve'),
            'reject' => $allowed('reject'),
            'reimburse' => $allowed('reimburse'),
        ];
    }

    /**
     * Apply a named transition under a row lock, so that two concurrent
     * requests cannot both succeed.
     *
     * @throws ValidationException
     */
    private function apply(
        string $transition,
        Expense $expense,
        User $actor,
        ?string $reason = null
    ): Expense {
        $config = self::TRANSITIONS[$transition];

        $result = DB::transaction(function () use ($config, $transition, $expense, $actor, $reason): Expense {
            $locked = Expense::query()
                ->with('status')
                ->whereKey($expense->id)
                ->lockForUpdate()
                ->firstOrFail();

            $violation = $this->violation($transition, $locked, $actor);

            if ($violation !== null) {
                throw ValidationException::withMessages(['expense' => $violation]);
            }

            if ($transition === 'submit') {
                $this->receipts->assertPresent($locked);
            }

            $before = $this->auditLogService->snapshot($locked);

            $locked->forceFill([
                'status_id' => ExpenseStatus::idForKey($config['to']),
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

        if ($config['decision'] !== null) {
            $this->notifyClaimant($result, $config['decision'], $reason);
        }

        return $result;
    }

    /**
     * The business rules for a transition. These are enforced here as well as
     * in the policy, because super admins bypass policies.
     *
     * Returns the reason the transition is refused, or null when allowed.
     */
    private function violation(
        string $transition,
        Expense $expense,
        User $actor
    ): ?string {
        if (! in_array($expense->status?->system_key, self::TRANSITIONS[$transition]['from'], true)) {
            return "You cannot {$transition} an expense in its current status.";
        }

        if ($expense->user_id === null) {
            return 'This expense no longer has a claimant.';
        }

        $isClaimant = $expense->user_id === $actor->id;

        if ($transition === 'submit') {
            return $isClaimant ? null : 'Only the claimant can submit an expense.';
        }

        if ($isClaimant) {
            return "You cannot {$transition} your own expense.";
        }

        if ($transition === 'reimburse') {
            if (! $expense->is_reimbursable) {
                return 'This expense is not reimbursable.';
            }

            // Segregation of duties, ISO 27001 A.5.3.
            if ($expense->approved_by === $actor->id) {
                return 'The approver cannot also reimburse an expense.';
            }
        }

        return null;
    }

    /**
     * The workflow columns each transition writes.
     *
     * @return array<string, mixed>
     */
    private function attributes(
        string $transition,
        User $actor,
        ?string $reason
    ): array {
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
            'reject' => [
                'rejected_at' => now(),
                'rejection_reason' => $reason,
            ],
            default => ['reimbursed_at' => now()],
        };
    }

    /**
     * Tell the claimant about a decision. Runs after the transaction commits.
     */
    private function notifyClaimant(
        Expense $expense,
        string $decision,
        ?string $reason
    ): void {
        $expense->loadMissing('claimant');

        $expense->claimant?->notify(new ExpenseDecisionNotification(
            $expense->id,
            $expense->reference,
            $decision,
            $decision === 'rejected' ? $reason : null,
        ));
    }
}
