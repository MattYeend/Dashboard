<?php

declare(strict_types=1);

namespace App\Services\ProjectStatuses;

use App\Actions\RestoreResource;
use App\Models\Log;
use App\Models\ProjectStatus;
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
     * Restore a soft-deleted project status.
     *
     * @throws \Exception
     */
    public function restore(
        ProjectStatus $projectStatus,
        int $restoredBy,
        ?User $actor = null
    ): ProjectStatus {
        $actor ??= User::findOrFail($restoredBy);

        return $this->restoreResource->handle(
            $projectStatus,
            function (ProjectStatus $projectStatus) use ($actor, $restoredBy): void {
                $projectStatus->restored_by = $restoredBy;
                $projectStatus->restored_at = now();
                $projectStatus->save();

                $this->auditLogService->record(
                    Log::ACTION_RESTORE_PROJECT_STATUS,
                    $actor,
                    $projectStatus,
                    ['before' => $this->auditLogService->snapshot($projectStatus)],
                );
            });
    }

    /**
     * Restore multiple soft-deleted project statuses.
     *
     * @param  array<int, int>  $projectStatusIds
     * @return int Number of project statuses restored
     *
     * @throws \Exception
     */
    public function restoreMultiple(array $projectStatusIds, int $restoredBy): int
    {
        $count = 0;

        DB::transaction(function () use ($projectStatusIds, $restoredBy, &$count) {
            $actor = User::findOrFail($restoredBy);

            /** @var Collection<int, ProjectStatus> $projectStatuses */
            $projectStatuses = ProjectStatus::withTrashed()
                ->whereIn('id', $projectStatusIds)
                ->get();

            foreach ($projectStatuses as $projectStatus) {
                if ($projectStatus->trashed()) {
                    $this->restore($projectStatus, $restoredBy, $actor);
                    $count++;
                }
            }
        });

        return $count;
    }
}
