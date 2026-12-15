<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrderStatuses;

use App\Models\PurchaseOrderStatus;

class FormatterService
{
    /**
     * Format a single purchase order status with all data.
     *
     * @return array<string, mixed>
     */
    public function format(PurchaseOrderStatus $purchaseOrderStatus): array
    {
        return [
            'id' => $purchaseOrderStatus->id,
            'title' => $purchaseOrderStatus->title,
            'description' => $purchaseOrderStatus->description,
            'background_colour' => $purchaseOrderStatus->background_colour,
            'text_colour' => $purchaseOrderStatus->text_colour,
            'system_key' => $purchaseOrderStatus->system_key,
            'is_system' => $purchaseOrderStatus->isSystem(),
            'meta' => $purchaseOrderStatus->meta,
            'created_at' => $purchaseOrderStatus->created_at,
            'updated_at' => $purchaseOrderStatus->updated_at,
            'deleted_at' => $purchaseOrderStatus->deleted_at,
            'restored_at' => $purchaseOrderStatus->restored_at,
            'creator' => $purchaseOrderStatus->creator ? ['id' => $purchaseOrderStatus->creator->id, 'name' => $purchaseOrderStatus->creator->name] : null,
            'updater' => $purchaseOrderStatus->updater ? ['id' => $purchaseOrderStatus->updater->id, 'name' => $purchaseOrderStatus->updater->name] : null,
            'deleter' => $purchaseOrderStatus->deleter ? ['id' => $purchaseOrderStatus->deleter->id, 'name' => $purchaseOrderStatus->deleter->name] : null,
            'restorer' => $purchaseOrderStatus->restorer ? ['id' => $purchaseOrderStatus->restorer->id, 'name' => $purchaseOrderStatus->restorer->name] : null,
        ];
    }
}
