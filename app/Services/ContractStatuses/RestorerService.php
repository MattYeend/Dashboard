<?php

declare(strict_types=1);

namespace App\Services\ContractStatuses;

use App\Actions\RestoreResource;
use App\Models\ContractStatus;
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
     * Restore a soft-deleted contract status.
     *
     * @throws \Exception
     */
    public function restore(
        ContractStatus $contractStatus,
        int $restoredBy,
        ?User $actor = null
    ): ContractStatus {
        $actor ??= User::findOrFail($restoredBy);

        return $this->restoreResource->handle(
            $contractStatus,
            function (ContractStatus $contractStatus) use ($actor, $restoredBy): void {
                $contractStatus->restored_by = $restoredBy;
                $contractStatus->restored_at = now();
                $contractStatus->save();

                $this->auditLogService->record(
                    Log::ACTION_RESTORE_CONTRACT_STATUS,
                    $actor,
                    $contractStatus,
                    ['before' => $this->auditLogService->snapshot($contractStatus)],
                );
            });
    }
}
