<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Expense;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells a claimant that their expense was approved, rejected or reimbursed.
 * Carries only the reference, the decision and the reason.
 */
class ExpenseDecisionNotification extends BaseNotification
{
    public function __construct(
        private readonly int $expenseId,
        private readonly string $reference,
        private readonly string $decision,
        private readonly ?string $reason = null,
    ) {
        $this->afterCommit();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject($this->title())
            ->line("Your expense {$this->reference} has been {$this->decision}.");

        if ($this->reason !== null) {
            $message->line('Reason: '.$this->escapeMarkdown($this->reason));
        }

        return $message->action('View expense', $this->actionUrl());
    }

    protected function type(): string
    {
        return 'expense_decision';
    }

    protected function title(): string
    {
        return "Expense {$this->reference} {$this->decision}";
    }

    protected function body(): string
    {
        $body = "Your expense {$this->reference} has been {$this->decision}.";

        return $this->reason === null ? $body : "{$body} Reason: {$this->reason}";
    }

    protected function actionUrl(): string
    {
        return route('expenses.show', $this->expenseId);
    }

    protected function subjectType(): string
    {
        return Expense::class;
    }

    protected function subjectId(): int
    {
        return $this->expenseId;
    }

    /**
     * Mail lines are rendered as Markdown, so user text is escaped to stop it
     * producing links or formatting.
     */
    private function escapeMarkdown(string $text): string
    {
        $singleLine = (string) preg_replace('/\s+/', ' ', $text);

        return (string) preg_replace('/([\\\\`*_{}\[\]()<>#+\-.!|~])/', '\\\\$1', $singleLine);
    }
}
