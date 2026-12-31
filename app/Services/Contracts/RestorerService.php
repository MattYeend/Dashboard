<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Actions\RestoreResource;
use App\Models\Contract;
use App\Models\Log;
use App\Models\User;
use App\Services\AuditLogService;

class RestorerService
{
    /**
     * Inject the required services into the restorer service.
     */
    public function __construct(
        protected readonly AuditLogService $auditLogService,
        protected readonly RestoreResource $restoreResource,
    ) {}

    /**
     * Restore a soft-deleted contract.
     *
     * @throws \Exception
     */
    public function restore(
        Contract $contract,
        int $restoredBy,
        ?User $actor = null
    ): Contract {
        $actor ??= User::findOrFail($restoredBy);

        return $this->restoreResource->handle(
            $contract,
            function (Contract $contract) use ($actor, $restoredBy): void {
                $contract->restored_by = $restoredBy;
                $contract->restored_at = now();
                $contract->save();

                $this->auditLogService->record(
                    Log::ACTION_RESTORE_CONTRACT,
                    $actor,
                    $contract,
                    ['before' => $this->auditLogService->snapshot($contract)],
                );
            });
    }
}
