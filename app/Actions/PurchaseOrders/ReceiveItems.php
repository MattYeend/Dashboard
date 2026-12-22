<?php

declare(strict_types=1);

namespace App\Actions\PurchaseOrders;

use App\Models\Log;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\PurchaseOrders\ReceivingService;
use Illuminate\Support\Facades\DB;

class ReceiveItems
{
    /**
     * Inject the required services into the action.
     */
    public function __construct(
        private readonly ReceivingService $receiving,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * Receive goods and record the receipt in one transaction.
     *
     * @param  PurchaseOrder  $order  The order being received against.
     * @param  array<int|string, float|int|string>  $quantities  Item ID => quantity received now.
     * @param  User  $actor  The user receiving the goods.
     * @return PurchaseOrder The updated order.
     */
    public function handle(PurchaseOrder $order, array $quantities, User $actor): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $quantities, $actor): PurchaseOrder {
            $received = $this->receiving->receive($order, $quantities, $actor);

            $this->audit->record(
                Log::ACTION_RECEIVE_PURCHASE_ORDER,
                $actor,
                $received,
                ['quantities' => $quantities],
            );

            return $received;
        });
    }
}
