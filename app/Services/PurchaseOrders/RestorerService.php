<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Actions\RestoreResource;
use App\Models\Log;
use App\Models\PurchaseOrder;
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
     * Restore a soft-deleted purchase order.
     */
    public function restore(PurchaseOrder $purchaseOrder, int $restoredBy): PurchaseOrder
    {
        $actor = User::findOrFail($restoredBy);

        return $this->restoreResource->handle(
            $purchaseOrder,
            function (PurchaseOrder $purchaseOrder) use ($actor, $restoredBy): void {
                $purchaseOrder->restored_by = $restoredBy;
                $purchaseOrder->restored_at = now();
                $purchaseOrder->save();

                $this->auditLogService->record(
                    Log::ACTION_RESTORE_PURCHASE_ORDER,
                    $actor,
                    $purchaseOrder,
                    ['before' => $this->auditLogService->snapshot($purchaseOrder)],
                );
            });
    }
}
