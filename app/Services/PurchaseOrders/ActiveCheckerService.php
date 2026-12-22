<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderStatus;
use Illuminate\Auth\Access\AuthorizationException;

class ActiveCheckerService
{
    /**
     * Check if the purchase order is active (not soft-deleted).
     */
    public function isActive(PurchaseOrder $purchaseOrder): bool
    {
        return ! $purchaseOrder->trashed();
    }

    /**
     * Only an active Draft purchase order can be edited. Once an order has
     * been sent to the supplier it is a commitment and must not change.
     */
    public function isEditable(PurchaseOrder $purchaseOrder): bool
    {
        return $this->isActive($purchaseOrder)
            && $purchaseOrder->isStatus(PurchaseOrderStatus::KEY_DRAFT);
    }

    /**
     * Only an editable (Draft) purchase order can be sent.
     */
    public function isSendable(PurchaseOrder $purchaseOrder): bool
    {
        return $this->isEditable($purchaseOrder);
    }

    /**
     * Goods can be received against a Sent or Partially received order.
     */
    public function isReceivable(PurchaseOrder $purchaseOrder): bool
    {
        return $this->isActive($purchaseOrder)
            && ($purchaseOrder->isStatus(PurchaseOrderStatus::KEY_SENT)
                || $purchaseOrder->isStatus(PurchaseOrderStatus::KEY_PARTIALLY_RECEIVED));
    }

    /**
     * Only a Draft or Sent order can be cancelled.
     */
    public function isCancellable(PurchaseOrder $purchaseOrder): bool
    {
        return $this->isActive($purchaseOrder)
            && ($purchaseOrder->isStatus(PurchaseOrderStatus::KEY_DRAFT)
                || $purchaseOrder->isStatus(PurchaseOrderStatus::KEY_SENT));
    }

    /**
     * Only an active Draft or Cancelled purchase order can be deleted.
     */
    public function canBeDeleted(PurchaseOrder $purchaseOrder): bool
    {
        if (! $this->isActive($purchaseOrder)) {
            return false;
        }

        return $purchaseOrder->isStatus(PurchaseOrderStatus::KEY_DRAFT)
            || $purchaseOrder->isStatus(PurchaseOrderStatus::KEY_CANCELLED);
    }

    /**
     * Check if the purchase order can be restored or force deleted.
     */
    public function canBeRestoredOrForceDeleted(PurchaseOrder $purchaseOrder): bool
    {
        return $purchaseOrder->trashed();
    }

    /**
     * Lines can only be added, changed, deleted or restored on a Draft order.
     *
     * @throws AuthorizationException
     */
    public function assertLinesEditable(PurchaseOrder $purchaseOrder): void
    {
        if (! $this->isEditable($purchaseOrder)) {
            throw new AuthorizationException('Lines can only be changed while the purchase order is a draft.');
        }
    }

    /**
     * Whether the order that owns the given line is an editable Draft.
     */
    public function itemOrderIsEditable(PurchaseOrderItem $purchaseOrderItem): bool
    {
        $purchaseOrder = PurchaseOrder::query()->find($purchaseOrderItem->purchase_order_id);

        return $purchaseOrder !== null && $this->isEditable($purchaseOrder);
    }

    /**
     * @throws AuthorizationException
     */
    public function assertItemOrderEditable(PurchaseOrderItem $purchaseOrderItem): void
    {
        if (! $this->itemOrderIsEditable($purchaseOrderItem)) {
            throw new AuthorizationException('Lines can only be changed while the purchase order is a draft.');
        }
    }

        /**
     * Lock the order row and ensure its lines can still be changed.
     *
     * Must be called inside a database transaction.
     *
     * @throws AuthorizationException
     */
    public function lockEditableOrder(int $purchaseOrderId): PurchaseOrder
    {
        $purchaseOrder = PurchaseOrder::withTrashed()->lockForUpdate()->findOrFail($purchaseOrderId);

        $this->assertLinesEditable($purchaseOrder);

        return $purchaseOrder;
    }

    /**
     * Lock several orders in ID order, to avoid deadlocks during bulk changes.
     *
     * Must be called inside a database transaction.
     *
     * @param  array<int, int>  $purchaseOrderIds
     */
    public function lockOrders(array $purchaseOrderIds): void
    {
        PurchaseOrder::withTrashed()
            ->whereKey($purchaseOrderIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }
}