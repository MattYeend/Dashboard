<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrderItems;

use App\Actions\DeleteResource;
use App\Models\Log;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\PurchaseOrders\ActiveCheckerService as PurchaseOrderActiveCheckerService;
use App\Services\PurchaseOrders\TotalsService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class DeleterService
{
    /**
     * Inject the required services into the deleter service.
     */
    public function __construct(
        protected readonly AuditLogService $auditLogService,
        protected readonly DeleteResource $deleteResource,
        protected readonly ActiveCheckerService $activeChecker,
        protected readonly PurchaseOrderActiveCheckerService $orderChecker,
        protected readonly TotalsService $totals,
    ) {}

    /**
     * Soft delete a purchase order item.
     *
     * @throws AuthorizationException
     * @throws \Exception
     */
    public function delete(PurchaseOrderItem $purchaseOrderItem, int $deletedBy, ?User $actor = null): bool
    {
        $actor ??= User::findOrFail($deletedBy);

        return DB::transaction(function () use ($purchaseOrderItem, $deletedBy, $actor): bool {
            $this->orderChecker->lockEditableOrder($purchaseOrderItem->purchase_order_id);

            // Re-read under the lock, in case stock or status changed.
            $purchaseOrderItem->refresh();
            $this->assertDeletable($purchaseOrderItem);

            $deleted = $this->deleteResource->handle(
                $purchaseOrderItem,
                function (PurchaseOrderItem $purchaseOrderItem) use ($actor, $deletedBy): void {
                    $purchaseOrderItem->deleted_by = $deletedBy;
                    $purchaseOrderItem->deleted_at = now();
                    $purchaseOrderItem->save();

                    $this->auditLogService->record(
                        Log::ACTION_DELETE_PURCHASE_ORDER_ITEM,
                        $actor,
                        $purchaseOrderItem,
                        ['before' => $this->auditLogService->snapshot($purchaseOrderItem)],
                    );
                });

            if ($deleted) {
                $this->totals->recalculateForItem($purchaseOrderItem);
            }

            return $deleted;
        });
    }

    /**
     * Force delete a purchase order item (permanent deletion).
     *
     * Only soft-deleted lines reach this point, and they are already excluded
     * from the totals, so no recalculation is needed.
     *
     * @throws \Exception
     */
    public function forceDelete(PurchaseOrderItem $purchaseOrderItem, int $deletedBy): bool
    {
        $actor = User::findOrFail($deletedBy);

        return $this->deleteResource->forceHandle(
            $purchaseOrderItem,
            function (PurchaseOrderItem $purchaseOrderItem) use ($actor): void {
                $this->auditLogService->record(
                    Log::ACTION_FORCE_DELETE_PURCHASE_ORDER_ITEM,
                    $actor,
                    $purchaseOrderItem,
                    ['before' => $this->auditLogService->snapshot($purchaseOrderItem)],
                );
            });
    }

    /**
     * Delete multiple purchase order items, skipping any that cannot be deleted.
     *
     * @param  array<int, int>  $purchaseOrderItemIds
     *
     * @throws \Exception
     */
    public function deleteMultiple(array $purchaseOrderItemIds, int $deletedBy): int
    {
        $count = 0;
        $actor = User::findOrFail($deletedBy);
        $orderIds = PurchaseOrderItem::whereIn('id', $purchaseOrderItemIds)
            ->distinct()
            ->pluck('purchase_order_id')
            ->all();

        DB::transaction(function () use ($purchaseOrderItemIds, $deletedBy, $actor, $orderIds, &$count): void {
            $this->orderChecker->lockOrders($orderIds);

            $items = PurchaseOrderItem::whereIn('id', $purchaseOrderItemIds)->get();

            foreach ($items as $purchaseOrderItem) {
                if (! $this->activeChecker->canBeDeleted($purchaseOrderItem)
                    || ! $this->orderChecker->itemOrderIsEditable($purchaseOrderItem)) {
                    continue;
                }

                if ($this->delete($purchaseOrderItem, $deletedBy, $actor)) {
                    $count++;
                }
            }
        });

        return $count;
    }

    /**
     * A line that has received stock, or whose purchase order is deleted or
     * no longer a draft, cannot be deleted.
     *
     * @throws AuthorizationException
     */
    private function assertDeletable(PurchaseOrderItem $purchaseOrderItem): void
    {
        if (! $this->activeChecker->canBeDeleted($purchaseOrderItem)) {
            throw new AuthorizationException(
                'This purchase order item cannot be deleted because stock has been received against it, or it has already been deleted.'
            );
        }

        $this->orderChecker->assertItemOrderEditable($purchaseOrderItem);
    }
}
