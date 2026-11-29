<?php

declare(strict_types=1);

namespace App\Services\ProjectStatuses;

use App\Actions\DeleteResource;
use App\Models\Log;
use App\Models\ProjectStatus;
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
     * Soft delete a project status.
     *
     * @throws AuthorizationException
     * @throws \Exception
     */
    public function delete(ProjectStatus $projectStatus, int $deletedBy, ?User $actor = null): bool
    {
        $this->assertNotSystem($projectStatus);

        $actor ??= User::findOrFail($deletedBy);

        return $this->deleteResource->handle(
            $projectStatus,
            function (ProjectStatus $projectStatus) use ($actor, $deletedBy): void {
                $projectStatus->deleted_by = $deletedBy;
                $projectStatus->deleted_at = now();
                $projectStatus->save();

                $this->auditLogService->record(
                    Log::ACTION_DELETE_PROJECT_STATUS,
                    $actor,
                    $projectStatus,
                    ['before' => $this->auditLogService->snapshot($projectStatus)],
                );
            });
    }

    /**
     * Force delete a project status (permanent deletion).
     *
     * @throws AuthorizationException
     * @throws \Exception
     */
    public function forceDelete(ProjectStatus $projectStatus, int $deletedBy): bool
    {
        $this->assertNotSystem($projectStatus);

        $actor = User::findOrFail($deletedBy);

        return $this->deleteResource->forceHandle(
            $projectStatus,
            function (ProjectStatus $projectStatus) use ($actor): void {
                $this->auditLogService->record(
                    Log::ACTION_FORCE_DELETE_PROJECT_STATUS,
                    $actor,
                    $projectStatus,
                    ['before' => $this->auditLogService->snapshot($projectStatus)],
                );
            });
    }

    /**
     * Delete multiple project statuses, skipping system statuses.
     *
     * @param  array<int, int>  $projectStatusIds
     *
     * @throws \Exception
     */
    public function deleteMultiple(array $projectStatusIds, int $deletedBy): int
    {
        $count = 0;

        DB::transaction(function () use ($projectStatusIds, $deletedBy, &$count) {
            $actor = User::findOrFail($deletedBy);
            $projectStatuses = ProjectStatus::whereIn('id', $projectStatusIds)->get();

            foreach ($projectStatuses as $projectStatus) {
                if ($projectStatus->isSystem()) {
                    continue;
                }

                if ($this->delete($projectStatus, $deletedBy, $actor)) {
                    $count++;
                }
            }
        });

        return $count;
    }

    /**
     * System statuses drive workflow code and can never be removed.
     *
     * @throws AuthorizationException
     */
    private function assertNotSystem(ProjectStatus $projectStatus): void
    {
        if ($this->activeChecker->isSystem($projectStatus)) {
            throw new AuthorizationException('System statuses cannot be deleted.');
        }
    }
}
