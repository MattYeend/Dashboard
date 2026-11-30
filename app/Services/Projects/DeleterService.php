<?php

declare(strict_types=1);

namespace App\Services\Projects;

use App\Actions\DeleteResource;
use App\Models\Log;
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
     * Soft delete a project.
     *
     * @throws AuthorizationException
     * @throws \Exception
     */
    public function delete(Project $project, int $deletedBy, ?User $actor = null): bool
    {
        $this->assertDeletable($project);

        $actor ??= User::findOrFail($deletedBy);

        return $this->deleteResource->handle(
            $project,
            function (Project $project) use ($actor, $deletedBy): void {
                $project->deleted_by = $deletedBy;
                $project->deleted_at = now();
                $project->save();

                $this->auditLogService->record(
                    Log::ACTION_DELETE_PROJECT,
                    $actor,
                    $project,
                    ['before' => $this->auditLogService->snapshot($project)],
                );
            });
    }

    /**
     * Force delete a project (permanent deletion).
     *
     * @throws \Exception
     */
    public function forceDelete(Project $project, int $deletedBy): bool
    {
        $actor = User::findOrFail($deletedBy);

        return $this->deleteResource->forceHandle(
            $project,
            function (Project $project) use ($actor): void {
                $this->auditLogService->record(
                    Log::ACTION_FORCE_DELETE_PROJECT,
                    $actor,
                    $project,
                    ['before' => $this->auditLogService->snapshot($project)],
                );
            });
    }

    /**
     * Delete multiple projects, skipping any whose status does not allow it.
     *
     * @param  array<int, int>  $projectIds
     *
     * @throws \Exception
     */
    public function deleteMultiple(array $projectIds, int $deletedBy): int
    {
        $count = 0;

        DB::transaction(function () use ($projectIds, $deletedBy, &$count) {
            $actor = User::findOrFail($deletedBy);
            $projects = Project::whereIn('id', $projectIds)->get();

            foreach ($projects as $project) {
                if (! $this->activeChecker->canBeDeleted($project)) {
                    continue;
                }

                if ($this->delete($project, $deletedBy, $actor)) {
                    $count++;
                }
            }
        });

        return $count;
    }

    /**
     * Only projects in certain statuses can be deleted.
     *
     * @throws AuthorizationException
     */
    private function assertDeletable(Project $project): void
    {
        if (! $this->activeChecker->canBeDeleted($project)) {
            throw new AuthorizationException(
                'Only projects in these statuses can be deleted: '
                .$this->activeChecker->describe(ActiveCheckerService::DELETABLE_STATUSES).'.'
            );
        }
    }
}
