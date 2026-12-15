<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrderStatuses;

use App\Actions\RestoreResource;
use App\Models\Log;
use App\Models\PurchaseOrderStatus;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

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
     * Restore a soft-deleted purchase order status.
     *
     * @throws \Exception
     */
    public function restore(
        PurchaseOrderStatus $purchaseOrderStatus,
        int $restoredBy,
        ?User $actor = null
    ): PurchaseOrderStatus {
        $actor ??= User::findOrFail($restoredBy);

        return $this->restoreResource->handle(
            $purchaseOrderStatus,
            function (PurchaseOrderStatus $purchaseOrderStatus) use ($actor, $restoredBy): void {
                $purchaseOrderStatus->restored_by = $restoredBy;
                $purchaseOrderStatus->restored_at = now();
                $purchaseOrderStatus->save();

                $this->auditLogService->record(
                    Log::ACTION_RESTORE_PURCHASE_ORDER_STATUS,
                    $actor,
                    $purchaseOrderStatus,
                    ['before' => $this->auditLogService->snapshot($purchaseOrderStatus)],
                );
            });
    }

    /**
     * Restore multiple soft-deleted purchase order statuses.
     *
     * @param  array<int, int>  $purchaseOrderStatusIds
     * @return int Number of purchase order statuses restored
     *
     * @throws \Exception
     */
    public function restoreMultiple(
        array $purchaseOrderStatusIds,
        int $restoredBy
    ): int {
        $count = 0;

        DB::transaction(function () use ($purchaseOrderStatusIds, $restoredBy, &$count) {
            $actor = User::findOrFail($restoredBy);

            /** @var Collection<int,PurchaseOrderStatus> $purchaseOrderStatuses */
            $purchaseOrderStatuses = PurchaseOrderStatus::withTrashed()
                ->whereIn('id', $purchaseOrderStatusIds)
                ->get();

            foreach ($purchaseOrderStatuses as $purchaseOrderStatus) {
                if ($purchaseOrderStatus->trashed()) {
                    $this->restore($purchaseOrderStatus, $restoredBy, $actor);
                    $count++;
                }
            }
        });

        return $count;
    }
}
