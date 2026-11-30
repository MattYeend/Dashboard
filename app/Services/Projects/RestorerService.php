<?php

declare(strict_types=1);

namespace App\Services\Projects;

use App\Actions\RestoreResource;
use App\Models\Log;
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
     * Restore a soft-deleted project.
     *
     * @throws \Exception
     */
    public function restore(
        Project $project,
        int $restoredBy,
        ?User $actor = null
    ): Project {
        $actor ??= User::findOrFail($restoredBy);

        return $this->restoreResource->handle(
            $project,
            function (Project $project) use ($actor, $restoredBy): void {
                $project->restored_by = $restoredBy;
                $project->restored_at = now();
                $project->save();

                $this->auditLogService->record(
                    Log::ACTION_RESTORE_PROJECT,
                    $actor,
                    $project,
                    ['before' => $this->auditLogService->snapshot($project)],
                );
            });
    }

    /**
     * Restore multiple soft-deleted projects.
     *
     * @param  array<int, int>  $projectIds
     * @return int Number of projects restored
     *
     * @throws \Exception
     */
    public function restoreMultiple(array $projectIds, int $restoredBy): int
    {
        $count = 0;

        DB::transaction(function () use ($projectIds, $restoredBy, &$count) {
            $actor = User::findOrFail($restoredBy);

            /** @var Collection<int, Project> $projects */
            $projects = Project::withTrashed()
                ->whereIn('id', $projectIds)
                ->get();

            foreach ($projects as $project) {
                if ($project->trashed()) {
                    $this->restore($project, $restoredBy, $actor);
                    $count++;
                }
            }
        });

        return $count;
    }
}
