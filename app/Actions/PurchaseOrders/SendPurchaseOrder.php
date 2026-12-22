<?php

declare(strict_types=1);

namespace App\Actions\PurchaseOrders;

use App\Mail\PurchaseOrderMail;
use App\Models\Log;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderStatus;
use App\Models\User;
use App\Notifications\PurchaseOrderApprovalNeeded;
use App\Services\AuditLogService;
use App\Services\PurchaseOrders\ActiveCheckerService;
use App\Services\PurchaseOrders\TotalsService;
use App\Services\PurchaseOrders\TransitionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

class SendPurchaseOrder
{
    /**
     * Inject the required services into the action.
     */
    public function __construct(
        private readonly TransitionService $transitions,
        private readonly TotalsService $totals,
        private readonly ActiveCheckerService $activeChecker,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * Send the purchase order to its supplier.
     *
     * The order is locked while it is recalculated, checked, transitioned and
     * audited. The supplier email is queued once the transaction has succeeded.
     *
     * @param  PurchaseOrder  $order  The order to send.
     * @param  User  $actor  The user sending the order.
     * @return PurchaseOrder The sent order.
     */
    public function handle(PurchaseOrder $order, User $actor): PurchaseOrder
    {
        // Outside the transaction, so a rejection does not discard the notification.
        if ($this->activeChecker->isSendable($order)
            && $this->transitions->requiresSecondApprover($order)
            && $this->transitions->isRequester($order, $actor)) {
            $this->notifyApprovers($order, $actor);
        }

        $sent = DB::transaction(function () use ($order, $actor): PurchaseOrder {
            $locked = PurchaseOrder::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            $this->totals->recalculate($locked);
            $this->transitions->assertSendable($locked);
            $this->transitions->assertApproval($locked, $actor);

            $sent = $this->transitions->to($locked, PurchaseOrderStatus::KEY_SENT, $actor, ['sent_at' => now()]);

            $this->audit->record(Log::ACTION_SEND_PURCHASE_ORDER, $actor, $sent);

            return $sent;
        });

        Mail::to($sent->supplier->email)->queue(new PurchaseOrderMail($sent));

        return $sent;
    }

    /**
     * Notify eligible approvers in the order's organisation, at most once an hour.
     *
     * @param  PurchaseOrder  $order  The order awaiting approval.
     * @param  User  $actor  The user who attempted to send it.
     */
    private function notifyApprovers(PurchaseOrder $order, User $actor): void
    {
        RateLimiter::attempt("po-approval:{$order->id}", 1, function () use ($order, $actor): void {
            $approvers = User::permission('approve purchase order')
                ->whereHas('organisations', fn ($query) => $query->whereKey($order->organisation_id))
                ->whereKeyNot(array_filter([$actor->id, $order->buyer_id, $order->created_by]))
                ->get();

            Notification::send($approvers, new PurchaseOrderApprovalNeeded($order->id, (string) $order->po_number));
        }, 3600);
    }
}
