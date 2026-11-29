<?php

declare(strict_types=1);

namespace App\Services\ProjectStatuses;

use App\Actions\UpdateResource;
use App\Models\Log;
use App\Models\ProjectStatus;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdaterService
{
    /**
     * Inject the required services into the updater service.
     */
    public function __construct(
        protected readonly DataPreparationService $dataPreparation,
        protected readonly AuditLogService $auditLogService,
        protected readonly UpdateResource $updateResource,
        protected readonly ActiveCheckerService $activeChecker,
    ) {}

    /**
     * Update an existing project status.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     * @throws \Exception
     */
    public function update(
        ProjectStatus $projectStatus,
        array $data,
        int $updatedBy
    ): ProjectStatus {
        $actor = User::findOrFail($updatedBy);
        $projectStatusData = $this->dataPreparation->prepareForUpdate($data);

        return DB::transaction(function () use ($projectStatus, $projectStatusData, $actor, $updatedBy): ProjectStatus {
            $projectStatus = ProjectStatus::query()
                ->whereKey($projectStatus->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertTitleUnchangedForSystemStatus($projectStatus, $projectStatusData);

            $before = $this->auditLogService->snapshot($projectStatus);

            return $this->updateResource->handle(
                $projectStatus,
                $projectStatusData,
                function (ProjectStatus $projectStatus) use ($actor, $before, $updatedBy): void {
                    $projectStatus->forceFill([
                        'updated_by' => $updatedBy,
                    ])->save();

                    $fresh = $projectStatus->fresh();

                    $this->auditLogService->record(
                        Log::ACTION_UPDATE_PROJECT_STATUS,
                        $actor,
                        $fresh,
                        [
                            'before' => $before,
                            'after' => $this->auditLogService->snapshot($fresh),
                        ],
                    );
                });
        });
    }

    /**
     * System statuses keep their title because their system_key drives
     * workflow code. Description and colours may still be changed.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function assertTitleUnchangedForSystemStatus(ProjectStatus $projectStatus, array $data): void
    {
        if (! array_key_exists('title', $data)) {
            return;
        }

        if ($this->activeChecker->canBeRenamed($projectStatus)) {
            return;
        }

        if ($data['title'] !== $projectStatus->title) {
            throw ValidationException::withMessages([
                'title' => 'The title of a system status cannot be changed.',
            ]);
        }
    }
}
