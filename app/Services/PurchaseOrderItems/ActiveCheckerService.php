<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrderItems;

use App\Models\PurchaseOrderItem;

class ActiveCheckerService
{
    /**
     * Check if the purchase order item is active (not soft-deleted).
     */
    public function isActive(PurchaseOrderItem $purchaseOrderItem): bool
    {
        return ! $purchaseOrderItem->trashed();
    }

    /**
     * Check if the purchase order item is soft-deleted.
     */
    public function isTrashed(PurchaseOrderItem $purchaseOrderItem): bool
    {
        return $purchaseOrderItem->trashed();
    }

    /**
     * Check if the purchase order the item belongs to is active.
     *
     * The relation excludes soft-deleted purchase orders, so a missing parent
     * means the parent is deleted. The PurchaseOrder workflow issue extends
     * this with status rules.
     */
    public function parentIsActive(PurchaseOrderItem $purchaseOrderItem): bool
    {
        $purchaseOrderItem->loadMissing('purchaseOrder');

        return $purchaseOrderItem->purchaseOrder !== null
            && ! $purchaseOrderItem->purchaseOrder->trashed();
    }

    /**
     * Check if the purchase order item can be edited.
     */
    public function canBeModified(PurchaseOrderItem $purchaseOrderItem): bool
    {
        return $this->isActive($purchaseOrderItem)
            && $this->parentIsActive($purchaseOrderItem);
    }

    /**
     * Check if anything has been received against the item.
     */
    public function hasReceivedStock(PurchaseOrderItem $purchaseOrderItem): bool
    {
        return (float) ($purchaseOrderItem->quantity_received ?? 0) > 0;
    }

    /**
     * Check if the purchase order item can be deleted. A line that has
     * received stock cannot be removed.
     */
    public function canBeDeleted(PurchaseOrderItem $purchaseOrderItem): bool
    {
        return $this->canBeModified($purchaseOrderItem)
            && ! $this->hasReceivedStock($purchaseOrderItem);
    }

    /**
     * Check if the purchase order item is soft-deleted and can be restored.
     */
    public function canBeRestoredOrForceDeleted(PurchaseOrderItem $purchaseOrderItem): bool
    {
        return $this->isTrashed($purchaseOrderItem);
    }

    /**
     * Check if the purchase order item is soft-deleted and can be force-deleted.
     */
    public function canBeForceDeleted(PurchaseOrderItem $purchaseOrderItem): bool
    {
        return $this->isTrashed($purchaseOrderItem);
    }
}
