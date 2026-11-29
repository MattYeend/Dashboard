<?php

declare(strict_types=1);

namespace App\Services\ProjectStatuses;

use App\Http\Requests\ProjectStatuses\ImportProjectStatusRequest;
use App\Http\Requests\ProjectStatuses\StoreProjectStatusRequest;
use App\Http\Requests\ProjectStatuses\UpdateProjectStatusRequest;
use App\Models\ProjectStatus;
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
     * Create a new project status.
     */
    public function store(
        StoreProjectStatusRequest $request
    ): ProjectStatus {
        return $this->creator->create(
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Update an existing project status.
     */
    public function update(
        UpdateProjectStatusRequest $request,
        ProjectStatus $projectStatus
    ): ProjectStatus {
        return $this->updater->update(
            $projectStatus,
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Soft delete a project status.
     */
    public function destroy(
        ProjectStatus $projectStatus,
        User $actor
    ): void {
        $this->destructor->delete($projectStatus, $actor->id);
    }

    /**
     * Restore a soft-deleted project status.
     */
    public function restore(
        int $id,
        User $actor
    ): ProjectStatus {
        $projectStatus = ProjectStatus::withTrashed()->findOrFail($id);

        return $this->restorer->restore($projectStatus, $actor->id);
    }

    /**
     * Force delete a project status, permanently removing it from the database.
     */
    public function forceDelete(
        int $id,
        User $actor
    ): void {
        $projectStatus = ProjectStatus::withTrashed()->findOrFail($id);

        $this->destructor->forceDelete($projectStatus, $actor->id);
    }

    /**
     * Bulk restore project statuses.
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

        $projectStatuses = ProjectStatus::onlyTrashed()
            ->whereIn('id', $requestedIds)
            ->get();

        $restored = [];

        foreach ($projectStatuses as $projectStatus) {
            /** @var ProjectStatus $projectStatus */
            $authoriseCallback($projectStatus);
            $this->restorer->restore($projectStatus, $actor->id);
            $restored[] = $projectStatus->id;
        }

        return [
            'restored' => $restored,
            'skipped' => $requestedIds
                ->diff($projectStatuses->pluck('id'))
                ->values()
                ->all(),
        ];
    }

    /**
     * Bulk soft delete project statuses. System statuses are skipped.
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

        $projectStatuses = ProjectStatus::whereIn('id', $requestedIds)->get();

        $deleted = [];
        $systemIds = [];

        foreach ($projectStatuses as $projectStatus) {
            /** @var ProjectStatus $projectStatus */
            if ($projectStatus->isSystem()) {
                $systemIds[] = $projectStatus->id;

                continue;
            }

            $authoriseCallback($projectStatus);
            $this->destructor->delete($projectStatus, $actor->id);
            $deleted[] = $projectStatus->id;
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
     * Import project statuses from an uploaded file.
     *
     * @return array{imported: int, skipped: array<int, array{row: int, reason: string}>}
     */
    public function import(
        ImportProjectStatusRequest $request
    ): array {
        return $this->importer->import(
            $request->file('file'),
            $request->user()->id
        );
    }

    /**
     * Export project statuses matching the given filters as a CSV download.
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
