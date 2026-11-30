<?php

declare(strict_types=1);

namespace App\Services\Milestones;

use App\Actions\RestoreResource;
use App\Models\Log;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class RestorerService
{
    /**
     * Inject the required services into the restorer service.
     */
    public function __construct(
        protected readonly AuditLogService $auditLogService,
        protected readonly RestoreResource $restoreResource,
    ) {}

    /**
     * Restore a soft-deleted milestone.
     *
     * @throws \Exception
     */
    public function restore(
        Milestone $milestone,
        int $restoredBy,
        ?User $actor = null
    ): Milestone {
        $actor ??= User::findOrFail($restoredBy);

        return $this->restoreResource->handle(
            $milestone,
            function (Milestone $milestone) use ($actor, $restoredBy): void {
                $milestone->restored_by = $restoredBy;
                $milestone->restored_at = now();
                $milestone->save();

                $this->auditLogService->record(
                    Log::ACTION_RESTORE_MILESTONE,
                    $actor,
                    $milestone,
                    ['before' => $this->auditLogService->snapshot($milestone)],
                );
            });
    }

    /**
     * Restore multiple soft-deleted milestones of one project.
     *
     * @param  array<int, int>  $milestoneIds
     * @return int Number of milestones restored
     *
     * @throws \Exception
     */
    public function restoreMultiple(Project $project, array $milestoneIds, int $restoredBy): int
    {
        $count = 0;

        DB::transaction(function () use ($project, $milestoneIds, $restoredBy, &$count) {
            $actor = User::findOrFail($restoredBy);

            /** @var Collection<int, Milestone> $milestones */
            $milestones = Milestone::withTrashed()
                ->where('project_id', $project->id)
                ->whereIn('id', $milestoneIds)
                ->get();

            foreach ($milestones as $milestone) {
                if ($milestone->trashed()) {
                    $this->restore($milestone, $restoredBy, $actor);
                    $count++;
                }
            }
        });

        return $count;
    }
}
