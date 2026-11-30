<?php

declare(strict_types=1);

namespace App\Services\Milestones;

use App\Actions\DeleteResource;
use App\Models\Log;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class DeleterService
{
    /**
     * Inject the required services into the deleter service.
     */
    public function __construct(
        protected readonly AuditLogService $auditLogService,
        protected readonly DeleteResource $deleteResource,
        protected readonly ActiveCheckerService $activeChecker,
    ) {}

    /**
     * Soft delete a milestone.
     *
     * @throws AuthorizationException
     * @throws \Exception
     */
    public function delete(Milestone $milestone, int $deletedBy, ?User $actor = null): bool
    {
        if (! $this->activeChecker->canBeDeleted($milestone)) {
            throw new AuthorizationException('A milestone that is already deleted cannot be deleted again.');
        }

        $actor ??= User::findOrFail($deletedBy);

        return $this->deleteResource->handle(
            $milestone,
            function (Milestone $milestone) use ($actor, $deletedBy): void {
                $milestone->deleted_by = $deletedBy;
                $milestone->deleted_at = now();
                $milestone->save();

                $this->auditLogService->record(
                    Log::ACTION_DELETE_MILESTONE,
                    $actor,
                    $milestone,
                    ['before' => $this->auditLogService->snapshot($milestone)],
                );
            });
    }

    /**
     * Force delete a milestone (permanent deletion).
     *
     * @throws \Exception
     */
    public function forceDelete(Milestone $milestone, int $deletedBy): bool
    {
        $actor = User::findOrFail($deletedBy);

        return $this->deleteResource->forceHandle(
            $milestone,
            function (Milestone $milestone) use ($actor): void {
                $this->auditLogService->record(
                    Log::ACTION_FORCE_DELETE_MILESTONE,
                    $actor,
                    $milestone,
                    ['before' => $this->auditLogService->snapshot($milestone)],
                );
            });
    }

    /**
     * Delete multiple milestones of one project.
     *
     * @param  array<int, int>  $milestoneIds
     *
     * @throws \Exception
     */
    public function deleteMultiple(Project $project, array $milestoneIds, int $deletedBy): int
    {
        $count = 0;

        DB::transaction(function () use ($project, $milestoneIds, $deletedBy, &$count) {
            $actor = User::findOrFail($deletedBy);
            $milestones = Milestone::query()
                ->where('project_id', $project->id)
                ->whereIn('id', $milestoneIds)
                ->get();

            foreach ($milestones as $milestone) {
                if ($this->delete($milestone, $deletedBy, $actor)) {
                    $count++;
                }
            }
        });

        return $count;
    }
}
