<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderStatus;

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
}
