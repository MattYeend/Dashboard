<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Actions\DeleteResource;
use App\Models\Contract;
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
     * Soft delete a contract.
     *
     * @throws AuthorizationException
     * @throws \Exception
     */
    public function delete(
        Contract $contract,
        int $deletedBy,
        ?User $actor = null
    ): bool {
        if (! $this->activeChecker->canBeDeleted($contract)) {
            throw new AuthorizationException('Only draft contracts can be deleted.');
        }

        $actor ??= User::findOrFail($deletedBy);

        return $this->deleteResource->handle(
            $contract,
            function (Contract $contract) use ($actor, $deletedBy): void {
                $contract->deleted_by = $deletedBy;
                $contract->deleted_at = now();
                $contract->save();

                $this->auditLogService->record(
                    Log::ACTION_DELETE_CONTRACT,
                    $actor,
                    $contract,
                    ['before' => $this->auditLogService->snapshot($contract)],
                );
            });
    }

    /**
     * Force delete a contract (permanent deletion).
     *
     * @throws \Exception
     */
    public function forceDelete(
        Contract $contract,
        int $deletedBy
    ): bool {
        $actor = User::findOrFail($deletedBy);

        return $this->deleteResource->forceHandle(
            $contract,
            function (Contract $contract) use ($actor): void {
                $this->auditLogService->record(
                    Log::ACTION_FORCE_DELETE_CONTRACT,
                    $actor,
                    $contract,
                    ['before' => $this->auditLogService->snapshot($contract)],
                );
            });
    }
}
