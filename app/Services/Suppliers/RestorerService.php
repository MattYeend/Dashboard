<?php

declare(strict_types=1);

namespace App\Services\Suppliers;

use App\Actions\RestoreResource;
use App\Models\Log;
use App\Models\Supplier;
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
     * Restore a soft-deleted supplier.
     */
    public function restore(Supplier $supplier, int $restoredBy): Supplier
    {
        $actor = User::findOrFail($restoredBy);

        return $this->restoreResource->handle(
            $supplier,
            function (Supplier $supplier) use ($actor, $restoredBy): void {
                $supplier->restored_by = $restoredBy;
                $supplier->restored_at = now();
                $supplier->save();

                $this->auditLogService->record(
                    Log::ACTION_RESTORE_SUPPLIER,
                    $actor,
                    $supplier,
                    ['before' => $this->auditLogService->snapshot($supplier)],
                );
            });
    }
}
