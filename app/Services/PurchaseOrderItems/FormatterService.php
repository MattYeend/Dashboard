<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrderItems;

use App\Models\PurchaseOrderItem;

class FormatterService
{
    /**
     * Shape a purchase order item for the frontend. Only whitelisted attributes
     * are returned, never the raw model.
     *
     * @return array<string, mixed>
     */
    public function format(PurchaseOrderItem $purchaseOrderItem): array
    {
        return [
            'id' => $purchaseOrderItem->id,
            'purchase_order_id' => $purchaseOrderItem->purchase_order_id,
            'product_id' => $purchaseOrderItem->product_id,
            'position' => $purchaseOrderItem->position,
            'name' => $purchaseOrderItem->name,
            'description' => $purchaseOrderItem->description,
            'unit' => $purchaseOrderItem->unit,
            'quantity' => $purchaseOrderItem->quantity,
            'unit_price' => $purchaseOrderItem->unit_price,
            'tax_rate' => $purchaseOrderItem->tax_rate,
            'quantity_received' => $purchaseOrderItem->quantity_received,
            'quantity_outstanding' => $purchaseOrderItem->quantityOutstanding(),
            'line_total' => $purchaseOrderItem->line_total,
            'line_tax' => $purchaseOrderItem->line_tax,
            'meta' => $purchaseOrderItem->meta,
            'created_at' => $purchaseOrderItem->created_at,
            'updated_at' => $purchaseOrderItem->updated_at,
            'deleted_at' => $purchaseOrderItem->deleted_at,
            'restored_at' => $purchaseOrderItem->restored_at,
            'purchaseOrder' => $purchaseOrderItem->purchaseOrder ? ['id' => $purchaseOrderItem->purchaseOrder->id, 'po_number' => $purchaseOrderItem->purchaseOrder->po_number] : null,
            'product' => $purchaseOrderItem->product ? ['id' => $purchaseOrderItem->product->id, 'name' => $purchaseOrderItem->product->name] : null,
            'creator' => $purchaseOrderItem->creator ? ['id' => $purchaseOrderItem->creator->id, 'name' => $purchaseOrderItem->creator->name] : null,
            'updater' => $purchaseOrderItem->updater ? ['id' => $purchaseOrderItem->updater->id, 'name' => $purchaseOrderItem->updater->name] : null,
            'deleter' => $purchaseOrderItem->deleter ? ['id' => $purchaseOrderItem->deleter->id, 'name' => $purchaseOrderItem->deleter->name] : null,
            'restorer' => $purchaseOrderItem->restorer ? ['id' => $purchaseOrderItem->restorer->id, 'name' => $purchaseOrderItem->restorer->name] : null,
        ];
    }
}
