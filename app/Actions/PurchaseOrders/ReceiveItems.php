<?php

declare(strict_types=1);

namespace App\Actions\PurchaseOrders;

use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\PurchaseOrders\ReceivingService;

class ReceiveItems
{
    public function __construct(
        private readonly ReceivingService $receiving,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * @param  array<int|string, float|int|string>  $quantities
     */
    public function handle(PurchaseOrder $order, array $quantities, User $actor): PurchaseOrder
    {
        $order = $this->receiving->receive($order, $quantities, $actor);

        $this->audit->log('purchase_order.received', $order, [
            'actor_id' => $actor->id,
            'quantities' => $quantities,
        ]);

        return $order;
    }
}