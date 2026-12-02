<?php

declare(strict_types=1);

namespace App\Services\Projects;

use App\Http\Requests\Projects\ImportProjectRequest;
use App\Http\Requests\Projects\StoreProjectRequest;
use App\Http\Requests\Projects\UpdateProjectRequest;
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
        protected readonly ActiveCheckerService $activeChecker,
    ) {}

    /**
     * Create a new project.
     */
    public function store(
        StoreProjectRequest $request
    ): Project {
        return $this->creator->create(
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Update an existing project.
     */
    public function update(
        UpdateProjectRequest $request,
        Project $project
    ): Project {
        return $this->updater->update(
            $project,
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Soft delete a project.
     */
    public function destroy(
        Project $project,
        User $actor
    ): void {
        $this->destructor->delete($project, $actor->id);
    }

    /**
     * Restore a soft-deleted project.
     */
    public function restore(
        int $id,
        User $actor
    ): Project {
        $project = Project::withTrashed()->findOrFail($id);

        return $this->restorer->restore($project, $actor->id);
    }

    /**
     * Force delete a project, permanently removing it from the database.
     */
    public function forceDelete(
        int $id,
        User $actor
    ): void {
        $project = Project::withTrashed()->findOrFail($id);

        $this->destructor->forceDelete($project, $actor->id);
    }

    /**
     * Bulk restore projects.
     *
     * @param  array<int, int>  $ids
     * @return array{restored: array<int, int>, skipped: array<int, int>}
     */
    public function bulkRestore(
        array $ids,
        User $actor,
        callable $authoriseCallback
    ): array {
        $requestedIds = collect($ids)->unique()->values();

        $projects = Project::onlyTrashed()
            ->whereIn('id', $requestedIds)
            ->orderBy('id')
            ->get();

        $restored = [];

        foreach ($projects as $project) {
            /** @var Project $project */
            $authoriseCallback($project);
            $this->restorer->restore($project, $actor->id);
            $restored[] = $project->id;
        }

        return [
            'restored' => $restored,
            'skipped' => $requestedIds
                ->diff($projects->pluck('id'))
                ->values()
                ->all(),
        ];
    }

    /**
     * Bulk soft delete projects. Projects whose status does not allow
     * deletion are skipped.
     *
     * Results are ordered by id so the response is deterministic on every
     * database driver, as a bare whereIn() has no guaranteed order.
     *
     * @param  array<int, int>  $ids
     * @return array{deleted: array<int, int>, skipped: array<int, int>}
     */
    public function bulkDelete(
        array $ids,
        User $actor,
        callable $authoriseCallback
    ): array {
        $requestedIds = collect($ids)->unique()->values();

        $projects = Project::whereIn('id', $requestedIds)
            ->orderBy('id')
            ->get();

        $deleted = [];

        foreach ($projects as $project) {
            /** @var Project $project */
            if (! $this->activeChecker->canBeDeleted($project)) {
                continue;
            }

            $authoriseCallback($project);
            $this->destructor->delete($project, $actor->id);
            $deleted[] = $project->id;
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
     * Import projects from an uploaded file.
     *
     * @return array{imported: int, skipped: array<int, array{row: int, reason: string}>}
     */
    public function import(
        ImportProjectRequest $request
    ): array {
        return $this->importer->import(
            $request->file('file'),
            $request->user()->id
        );
    }

    /**
     * Export projects matching the given filters as a CSV download.
     *
     * @param  array<string, mixed>  $filters
     */
    public function export(array $filters): StreamedResponse
    {
        return $this->exporter->export($filters);
    }

    /**
     * Expose the importer service for controller-level import actions
     * (preview/commit) that operate outside the request-driven import().
     */
    public function importer(): ImporterService
    {
        return $this->importer;
    }
}
