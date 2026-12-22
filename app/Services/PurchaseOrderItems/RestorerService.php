<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrderItems;

use App\Actions\RestoreResource;
use App\Models\Log;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\PurchaseOrders\ActiveCheckerService as PurchaseOrderActiveCheckerService;
use App\Services\PurchaseOrders\TotalsService;
use Illuminate\Auth\Access\AuthorizationException;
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
        protected readonly PurchaseOrderActiveCheckerService $orderChecker,
        protected readonly TotalsService $totals,
    ) {}

    /**
     * Restore a soft-deleted purchase order item.
     *
     * @throws AuthorizationException
     * @throws \Exception
     */
    public function restore(
        PurchaseOrderItem $purchaseOrderItem,
        int $restoredBy,
        ?User $actor = null
    ): PurchaseOrderItem {
        $actor ??= User::findOrFail($restoredBy);

        return DB::transaction(function () use ($purchaseOrderItem, $restoredBy, $actor): PurchaseOrderItem {
            $this->orderChecker->lockEditableOrder($purchaseOrderItem->purchase_order_id);

            $restored = $this->restoreResource->handle(
                $purchaseOrderItem,
                function (PurchaseOrderItem $purchaseOrderItem) use ($actor, $restoredBy): void {
                    $purchaseOrderItem->restored_by = $restoredBy;
                    $purchaseOrderItem->restored_at = now();
                    $purchaseOrderItem->save();

                    $this->auditLogService->record(
                        Log::ACTION_RESTORE_PURCHASE_ORDER_ITEM,
                        $actor,
                        $purchaseOrderItem,
                        ['before' => $this->auditLogService->snapshot($purchaseOrderItem)],
                    );
                });

            $this->totals->recalculateForItem($restored);

            return $restored;
        });
    }

    /**
     * Restore multiple soft-deleted purchase order items, skipping any whose
     * purchase order is no longer an editable draft.
     *
     * @param  array<int, int>  $purchaseOrderItemIds
     * @return int Number of purchase order items restored
     *
     * @throws \Exception
     */
    public function restoreMultiple(array $purchaseOrderItemIds, int $restoredBy): int
    {
        $count = 0;
        $actor = User::findOrFail($restoredBy);
        $orderIds = PurchaseOrderItem::withTrashed()
            ->whereIn('id', $purchaseOrderItemIds)
            ->distinct()
            ->pluck('purchase_order_id')
            ->all();

        DB::transaction(function () use ($purchaseOrderItemIds, $restoredBy, $actor, $orderIds, &$count): void {
            $this->orderChecker->lockOrders($orderIds);

            /** @var Collection<int, PurchaseOrderItem> $items */
            $items = PurchaseOrderItem::withTrashed()
                ->whereIn('id', $purchaseOrderItemIds)
                ->get();

            foreach ($items as $purchaseOrderItem) {
                if ($purchaseOrderItem->trashed()
                    && $this->orderChecker->itemOrderIsEditable($purchaseOrderItem)) {
                    $this->restore($purchaseOrderItem, $restoredBy, $actor);
                    $count++;
                }
            }
        });

        return $count;
    }
}
