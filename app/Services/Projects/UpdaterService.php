<?php

declare(strict_types=1);

namespace App\Services\Projects;

use App\Actions\UpdateResource;
use App\Models\Log;
use App\Models\Project;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Auth\Access\AuthorizationException;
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
     * Update an existing project.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     * @throws \Exception
     */
    public function update(
        Project $project,
        array $data,
        int $updatedBy
    ): Project {
        $actor = User::findOrFail($updatedBy);
        $projectData = $this->dataPreparation->prepareForUpdate($data);

        return DB::transaction(function () use ($project, $projectData, $actor, $updatedBy): Project {
            $project = Project::query()
                ->whereKey($project->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertEditable($project);
            $this->assertDatesAreConsistent($project, $projectData);

            $before = $this->auditLogService->snapshot($project);

            return $this->updateResource->handle(
                $project,
                $projectData,
                function (Project $project) use ($actor, $before, $updatedBy): void {
                    $project->forceFill([
                        'updated_by' => $updatedBy,
                    ])->save();

                    $fresh = $project->fresh();

                    $this->auditLogService->record(
                        Log::ACTION_UPDATE_PROJECT,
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
     * Only projects in certain statuses can be edited.
     *
     * @throws AuthorizationException
     */
    private function assertEditable(Project $project): void
    {
        if (! $this->activeChecker->isEditable($project)) {
            throw new AuthorizationException(
                'Only projects in these statuses can be edited: '
                .$this->activeChecker->describe(ActiveCheckerService::EDITABLE_STATUSES).'.'
            );
        }
    }

    /**
     * The due date must be on or after the start date once the update is applied.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function assertDatesAreConsistent(Project $project, array $data): void
    {
        $start = array_key_exists('start_date', $data)
            ? $data['start_date']
            : $project->start_date?->toDateString();

        $due = array_key_exists('due_date', $data)
            ? $data['due_date']
            : $project->due_date?->toDateString();

        if ($start !== null && $due !== null && $due < $start) {
            throw ValidationException::withMessages([
                'due_date' => 'The due date must be on or after the start date.',
            ]);
        }
    }
}
