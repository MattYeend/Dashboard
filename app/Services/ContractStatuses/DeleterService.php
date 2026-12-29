<?php

declare(strict_types=1);

namespace App\Services\ContractStatuses;

use App\Actions\DeleteResource;
use App\Models\ContractStatus;
use App\Models\Log;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Auth\Access\AuthorizationException;

class DeleterService
{
    /**
     * Inject the required services into the deleter service.
     */
    public function __construct(
        protected readonly AuditLogService $auditLogService,
        protected readonly ActiveCheckerService $activeChecker,
        protected readonly DeleteResource $deleteResource,
    ) {}

    /**
     * Soft delete a contract status.
     *
     * @throws AuthorizationException
     * @throws \Exception
     */
    public function delete(
        ContractStatus $contractStatus,
        int $deletedBy,
        ?User $actor = null
    ): bool {
        if (! $this->activeChecker->canBeDeleted($contractStatus)) {
            throw new AuthorizationException('System statuses cannot be deleted.');
        }

        $actor ??= User::findOrFail($deletedBy);

        return $this->deleteResource->handle(
            $contractStatus,
            function (ContractStatus $contractStatus) use ($actor, $deletedBy): void {
                $contractStatus->deleted_by = $deletedBy;
                $contractStatus->deleted_at = now();
                $contractStatus->save();

                $this->auditLogService->record(
                    Log::ACTION_DELETE_CONTRACT_STATUS,
                    $actor,
                    $contractStatus,
                    ['before' => $this->auditLogService->snapshot($contractStatus)],
                );
            });
    }

    /**
     * Force delete a contract status (permanent deletion).
     *
     * Only a trashed status can reach this, and a system status can never
     * be trashed, so no system guard is needed here.
     *
     * @throws \Exception
     */
    public function forceDelete(
        ContractStatus $contractStatus,
        int $deletedBy
    ): bool {
        $actor = User::findOrFail($deletedBy);

        return $this->deleteResource->forceHandle(
            $contractStatus,
            function (ContractStatus $contractStatus) use ($actor): void {
                $this->auditLogService->record(
                    Log::ACTION_FORCE_DELETE_CONTRACT_STATUS,
                    $actor,
                    $contractStatus,
                    ['before' => $this->auditLogService->snapshot($contractStatus)],
                );
            });
    }
}
