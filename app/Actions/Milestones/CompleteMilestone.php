<?php

declare(strict_types=1);

namespace App\Actions\Milestones;

use App\Models\Log;
use App\Models\Milestone;
use App\Models\User;
use App\Services\AuditLogService;

class CompleteMilestone
{
    /**
     * Inject the audit log service.
     */
    public function __construct(private readonly AuditLogService $audit) {}

    /**
     * Mark the milestone as completed.
     *
     * Completing an already completed milestone is a no-op, so the original
     * completion time is kept and no duplicate audit entry is written.
     */
    public function __invoke(Milestone $milestone, User $actor): Milestone
    {
        if ($milestone->completed_at !== null) {
            return $milestone;
        }

        $before = $this->audit->snapshot($milestone);

        $milestone->update([
            'completed_at' => now(),
            'updated_by' => $actor->id,
        ]);

        $this->audit->record(
            Log::ACTION_UPDATE_MILESTONE,
            $actor,
            $milestone,
            [
                'before' => $before,
                'after' => $this->audit->snapshot($milestone),
            ],
        );

        return $milestone;
    }
}
