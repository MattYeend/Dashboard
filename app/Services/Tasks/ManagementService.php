<?php

declare(strict_types=1);

namespace App\Services\Tasks;

use App\Http\Requests\Tasks\ImportTaskRequest;
use App\Http\Requests\Tasks\StoreTaskRequest;
use App\Http\Requests\Tasks\UpdateTaskRequest;
use App\Models\Task;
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
     * Create a new task.
     */
    public function store(
        StoreTaskRequest $request
    ): Task {
        return $this->creator->create(
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Update an existing task.
     */
    public function update(
        UpdateTaskRequest $request,
        Task $task
    ): Task {
        return $this->updater->update(
            $task,
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Soft delete a task.
     */
    public function destroy(
        Task $task,
        User $actor
    ): void {
        $this->destructor->delete($task, $actor->id);
    }

    /**
     * Restore a soft-deleted task.
     */
    public function restore(
        int $id,
        User $actor
    ): Task {
        $task = Task::withTrashed()->findOrFail($id);

        return $this->restorer->restore($task, $actor->id);
    }

    /**
     * Force delete a task, permanently removing it from the database.
     */
    public function forceDelete(
        int $id,
        User $actor
    ): void {
        $task = Task::withTrashed()->findOrFail($id);
        $this->destructor->forceDelete($task, $actor->id);
    }

    /**
     * Bulk restore tasks.
     *
     * Results are ordered by id so the response is deterministic on every
     * database driver, as a bare whereIn() has no guaranteed order.
     */
    public function bulkRestore(
        array $ids,
        User $actor,
        callable $authoriseCallback
    ): array {
        $requestedIds = collect($ids)->unique()->values();

        $tasks = Task::onlyTrashed()
            ->with('creator')
            ->whereIn('id', $requestedIds)
            ->orderBy('id')
            ->get();

        $restored = [];

        foreach ($tasks as $task) {
            /** @var Task $task */
            $authoriseCallback($task);
            $this->restorer->restore($task, $actor->id);
            $restored[] = $task->id;
        }

        return [
            'restored' => $restored,
            'skipped' => $requestedIds
                ->diff($tasks->pluck('id'))
                ->values()
                ->all(),
        ];
    }

    /**
     * Bulk soft delete tasks.
     *
     * Results are ordered by id so the response is deterministic on every
     * database driver, as a bare whereIn() has no guaranteed order.
     */
    public function bulkDelete(
        array $ids,
        User $actor,
        callable $authoriseCallback
    ): array {
        $requestedIds = collect($ids)->unique()->values();

        $tasks = Task::with('creator')
            ->whereIn('id', $requestedIds)
            ->orderBy('id')
            ->get();

        $deleted = [];

        foreach ($tasks as $task) {
            /** @var Task $task */
            $authoriseCallback($task);
            $this->destructor->delete($task, $actor->id);
            $deleted[] = $task->id;
        }

        return [
            'deleted' => $deleted,
            'skipped' => $requestedIds
                ->diff($tasks->pluck('id'))
                ->values()
                ->all(),
        ];
    }

    /**
     * Import tasks from an uploaded file.
     *
     * @return array{imported: int, skipped: array<int, array{row: int, reason: string}>}
     */
    public function import(
        ImportTaskRequest $request
    ): array {
        return $this->importer->import(
            $request->file('file'),
            $request->user()->id
        );
    }

    /**
     * Export tasks matching the given filters as a CSV download.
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
