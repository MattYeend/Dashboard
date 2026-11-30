<?php

declare(strict_types=1);

namespace App\Services\Milestones;

use App\Actions\CreateResource;
use App\Models\Log;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

class CreatorService
{
    /**
     * Inject the required services into the creator service.
     */
    public function __construct(
        protected readonly DataPreparationService $dataPreparation,
        protected readonly AuditLogService $auditLogService,
        protected readonly CreateResource $createResource,
        protected readonly ActiveCheckerService $activeChecker,
    ) {}

    /**
     * Create a new milestone inside the given project.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ModelNotFoundException
     * @throws ValidationException
     */
    public function create(Project $project, array $data, int $createdBy): Milestone
    {
        $actor = User::findOrFail($createdBy);

        return $this->createResource->handle(
            $data,
            function (array $data) use ($project, $createdBy, $actor): Milestone {
                $milestoneData = $this->dataPreparation->prepareForCreation($data);

                $this->assertWithinProject($project, $milestoneData['due_date']);

                $milestoneData['position'] ??= $this->nextPosition($project);

                $newMilestone = new Milestone($milestoneData);

                $newMilestone->forceFill([
                    'project_id' => $project->id,
                    'created_by' => $createdBy,
                ])->save();

                $this->auditLogService->record(
                    Log::ACTION_CREATE_MILESTONE,
                    $actor,
                    $newMilestone,
                    ['after' => $this->auditLogService->snapshot($newMilestone)],
                );

                return $newMilestone;
            });
    }

    /**
     * The due date must fall inside the project's start and due dates.
     *
     * @throws ValidationException
     */
    private function assertWithinProject(Project $project, string $dueDate): void
    {
        if (! $this->activeChecker->dueDateIsWithinProject($project, $dueDate)) {
            throw ValidationException::withMessages([
                'due_date' => $this->activeChecker->projectWindowMessage($project),
            ]);
        }
    }

    /**
     * The next free position at the end of the project's milestones.
     */
    private function nextPosition(Project $project): int
    {
        return (int) Milestone::query()
            ->where('project_id', $project->id)
            ->max('position') + 1;
    }
}
