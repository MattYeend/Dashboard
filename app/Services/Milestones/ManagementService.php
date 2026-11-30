<?php

declare(strict_types=1);

namespace App\Services\Milestones;

use App\Http\Requests\Milestones\ImportMilestoneRequest;
use App\Http\Requests\Milestones\StoreMilestoneRequest;
use App\Http\Requests\Milestones\UpdateMilestoneRequest;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\User;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManagementService
{
    /**
     * Inject the required services into the management service.
     */
    public function __construct(
        protected readonly CreatorService $creator,
        protected readonly UpdaterService $updater,
        protected readonly DeleterService $destructor,
        protected readonly RestorerService $restorer,
        protected readonly ImporterService $importer,
        protected readonly ExporterService $exporter,
    ) {}

    /**
     * Create a new milestone inside the given project.
     */
    public function store(
        Project $project,
        StoreMilestoneRequest $request
    ): Milestone {
        return $this->creator->create(
            $project,
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Update an existing milestone.
     */
    public function update(
        UpdateMilestoneRequest $request,
        Milestone $milestone
    ): Milestone {
        return $this->updater->update(
            $milestone,
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Soft delete a milestone.
     */
    public function destroy(
        Milestone $milestone,
        User $actor
    ): void {
        $this->destructor->delete($milestone, $actor->id);
    }

    /**
     * Restore a soft-deleted milestone of the given project.
     */
    public function restore(
        Project $project,
        int $id,
        User $actor
    ): Milestone {
        $milestone = Milestone::withTrashed()
            ->where('project_id', $project->id)
            ->findOrFail($id);

        return $this->restorer->restore($milestone, $actor->id);
    }

    /**
     * Force delete a milestone of the given project, permanently removing it.
     */
    public function forceDelete(
        Project $project,
        int $id,
        User $actor
    ): void {
        $milestone = Milestone::withTrashed()
            ->where('project_id', $project->id)
            ->findOrFail($id);

        $this->destructor->forceDelete($milestone, $actor->id);
    }

    /**
     * Bulk restore milestones of the given project.
     *
     * @param  array<int, int>  $ids
     * @return array{restored: array<int, int>, skipped: array<int, int>}
     */
    public function bulkRestore(
        Project $project,
        array $ids,
        User $actor,
        callable $authoriseCallback
    ): array {
        $requestedIds = collect($ids)->unique()->values();

        $milestones = Milestone::onlyTrashed()
            ->where('project_id', $project->id)
            ->whereIn('id', $requestedIds)
            ->orderBy('id')
            ->get();

        $restored = [];

        foreach ($milestones as $milestone) {
            /** @var Milestone $milestone */
            $authoriseCallback($milestone);
            $this->restorer->restore($milestone, $actor->id);
            $restored[] = $milestone->id;
        }

        return [
            'restored' => $restored,
            'skipped' => $requestedIds
                ->diff($milestones->pluck('id'))
                ->values()
                ->all(),
        ];
    }

    /**
     * Bulk soft delete milestones of the given project.
     *
     * @param  array<int, int>  $ids
     * @return array{deleted: array<int, int>, skipped: array<int, int>}
     */
    public function bulkDelete(
        Project $project,
        array $ids,
        User $actor,
        callable $authoriseCallback
    ): array {
        $requestedIds = collect($ids)->unique()->values();

        $milestones = Milestone::query()
            ->where('project_id', $project->id)
            ->whereIn('id', $requestedIds)
            ->orderBy('id')
            ->get();

        $deleted = [];

        foreach ($milestones as $milestone) {
            /** @var Milestone $milestone */
            $authoriseCallback($milestone);
            $this->destructor->delete($milestone, $actor->id);
            $deleted[] = $milestone->id;
        }

        return [
            'deleted' => $deleted,
            'skipped' => $requestedIds
                ->diff($deleted)
                ->values()
                ->all(),
        ];
    }

    /**
     * Import milestones into the given project from an uploaded file.
     *
     * @return array{imported: int, skipped: array<int, array{row: int, reason: string}>}
     */
    public function import(
        Project $project,
        ImportMilestoneRequest $request
    ): array {
        return $this->importer->forProject($project)->import(
            $request->file('file'),
            $request->user()->id
        );
    }

    /**
     * Export the project's milestones matching the given filters as a CSV download.
     *
     * @param  array<string, mixed>  $filters
     */
    public function export(Project $project, array $filters): StreamedResponse
    {
        return $this->exporter->export($project, $filters);
    }

    /**
     * Expose the importer, bound to the project, for controller-level import
     * actions (preview/commit) that operate outside the request-driven import().
     */
    public function importer(Project $project): ImporterService
    {
        return $this->importer->forProject($project);
    }
}
