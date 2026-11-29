<?php

declare(strict_types=1);

namespace App\Services\ProjectStatuses;

use App\Actions\CreateResource;
use App\Models\Log;
use App\Models\ProjectStatus;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class CreatorService
{
    /**
     * Inject the required services into the creator service.
     */
    public function __construct(
        protected readonly DataPreparationService $dataPreparation,
        protected readonly AuditLogService $auditLogService,
        protected readonly CreateResource $createResource,
    ) {}

    /**
     * Create a new project status.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ModelNotFoundException
     */
    public function create(array $data, int $createdBy): ProjectStatus
    {
        $actor = User::findOrFail($createdBy);

        return $this->createResource->handle(
            $data,
            function (array $data) use ($createdBy, $actor): ProjectStatus {
                $projectStatusData = $this->dataPreparation->prepareForCreation($data);

                $newProjectStatus = ProjectStatus::create($projectStatusData);

                $newProjectStatus->forceFill([
                    'created_by' => $createdBy,
                ])->save();

                $this->auditLogService->record(
                    Log::ACTION_CREATE_PROJECT_STATUS,
                    $actor,
                    $newProjectStatus,
                    ['after' => $this->auditLogService->snapshot($newProjectStatus)],
                );

                return $newProjectStatus;
            });
    }
}
