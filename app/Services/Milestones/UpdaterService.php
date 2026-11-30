<?php

declare(strict_types=1);

namespace App\Services\Milestones;

use App\Actions\UpdateResource;
use App\Models\Log;
use App\Models\Milestone;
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
     * Update an existing milestone.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     * @throws \Exception
     */
    public function update(
        Milestone $milestone,
        array $data,
        int $updatedBy
    ): Milestone {
        $actor = User::findOrFail($updatedBy);
        $milestoneData = $this->dataPreparation->prepareForUpdate($data);

        return DB::transaction(function () use ($milestone, $milestoneData, $actor, $updatedBy): Milestone {
            $milestone = Milestone::query()
                ->whereKey($milestone->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertEditable($milestone);
            $this->assertWithinProject($milestone, $milestoneData);

            $before = $this->auditLogService->snapshot($milestone);

            return $this->updateResource->handle(
                $milestone,
                $milestoneData,
                function (Milestone $milestone) use ($actor, $before, $updatedBy): void {
                    $milestone->forceFill([
                        'updated_by' => $updatedBy,
                    ])->save();

                    $fresh = $milestone->fresh();

                    $this->auditLogService->record(
                        Log::ACTION_UPDATE_MILESTONE,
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
     * A trashed milestone cannot be edited.
     *
     * @throws AuthorizationException
     */
    private function assertEditable(Milestone $milestone): void
    {
        if (! $this->activeChecker->isEditable($milestone)) {
            throw new AuthorizationException('A deleted milestone cannot be edited.');
        }
    }

    /**
     * A changed due date must still fall inside the parent project's dates.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function assertWithinProject(Milestone $milestone, array $data): void
    {
        if (! array_key_exists('due_date', $data)) {
            return;
        }

        $project = Project::query()->find($milestone->project_id);

        if ($project === null) {
            return;
        }

        if (! $this->activeChecker->dueDateIsWithinProject($project, $data['due_date'])) {
            throw ValidationException::withMessages([
                'due_date' => $this->activeChecker->projectWindowMessage($project),
            ]);
        }
    }
}
