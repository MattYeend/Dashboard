<?php

declare(strict_types=1);

namespace App\Actions\PurchaseOrders;

use App\Models\Log;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderStatus;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\PurchaseOrders\TransitionService;
use Illuminate\Support\Facades\DB;

class CancelPurchaseOrder
{
    /**
     * Inject the required services into the action.
     */
    public function __construct(
        private readonly TransitionService $transitions,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * Cancel the order and record the cancellation in one transaction.
     *
     * @param  PurchaseOrder  $order  The order to cancel.
     * @param  User  $actor  The user cancelling the order.
     * @return PurchaseOrder The cancelled order.
     */
    public function handle(PurchaseOrder $order, User $actor): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $actor): PurchaseOrder {
            $cancelled = $this->transitions->to(
                $order,
                PurchaseOrderStatus::KEY_CANCELLED,
                $actor,
                ['cancelled_at' => now()],
            );

            $this->audit->record(Log::ACTION_CANCEL_PURCHASE_ORDER, $actor, $cancelled);

            return $cancelled;
        });
    }
}
