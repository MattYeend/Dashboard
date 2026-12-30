<?php

declare(strict_types=1);

namespace App\Services\Users;

use App\Http\Requests\Users\ImportUserRequest;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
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
     * Create a new company user.
     */
    public function store(
        StoreUserRequest $request
    ): User {
        return $this->creator->create(
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Update an existing user.
     */
    public function update(
        UpdateUserRequest $request,
        User $user
    ): User {
        return $this->updater->update(
            $user,
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Soft delete a user.
     */
    public function destroy(
        User $user,
        User $actor
    ): void {
        $this->destructor->delete($user, $actor->id);
    }

    /**
     * Restore a soft-deleted user.
     */
    public function restore(
        int $id,
        User $actor
    ): User {
        $user = User::withTrashed()->findOrFail($id);

        return $this->restorer->restore($user, $actor->id);
    }

    /**
     * Force delete a user, permanently removing it from the
     * database.
     */
    public function forceDelete(
        int $id,
        User $actor
    ): void {
        $user = User::withTrashed()->findOrFail($id);
        $this->destructor->forceDelete($user, $actor->id);
    }

    /**
     * Bulk restore users.
     */
    public function bulkRestore(
        array $ids,
        User $actor,
        callable $authoriseCallback
    ): array {
        $requestedIds = collect($ids)->unique()->values();

        $users = User::onlyTrashed()
            ->whereIn('id', $requestedIds)
            ->orderBy('id')
            ->get();

        $restored = [];

        foreach ($users as $user) {
            /** @var User $user */
            $authoriseCallback($user);
            $this->restorer->restore($user, $actor->id);
            $restored[] = $user->id;
        }

        return [
            'restored' => $restored,
            'skipped' => $requestedIds
                ->diff($users->pluck('id'))
                ->values()
                ->all(),
        ];
    }

    /**
     * Bulk soft delete users.
     */
    public function bulkDelete(
        array $ids,
        User $actor,
        callable $authoriseCallback
    ): array {
        $requestedIds = collect($ids)->unique()->values();

        $users = User::whereIn('id', $requestedIds)
            ->orderBy('id')
            ->get();

        $deleted = [];

        foreach ($users as $user) {
            /** @var User $user */
            $authoriseCallback($user);
            $this->destructor->delete($user, $actor->id);
            $deleted[] = $user->id;
        }

        return [
            'deleted' => $deleted,
            'skipped' => $requestedIds
                ->diff($users->pluck('id'))
                ->values()
                ->all(),
        ];
    }

    /**
     * Import users from an uploaded file.
     *
     * @return array{imported: int, skipped: array<int, array{row: int, reason: string}>}
     */
    public function import(
        ImportUserRequest $request
    ): array {
        return $this->importer->import(
            $request->file('file'),
            $request->user()->id
        );
    }

    /**
     * Export users matching the given filters as a CSV download.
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
