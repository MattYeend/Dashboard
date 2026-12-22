<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderStatus;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class TransitionService
{
    /** @var array<string, array<int, string>> */
    private const ALLOWED = [
        PurchaseOrderStatus::KEY_SENT => [PurchaseOrderStatus::KEY_DRAFT],
        PurchaseOrderStatus::KEY_PARTIALLY_RECEIVED => [
            PurchaseOrderStatus::KEY_SENT,
            PurchaseOrderStatus::KEY_PARTIALLY_RECEIVED,
        ],
        PurchaseOrderStatus::KEY_RECEIVED => [
            PurchaseOrderStatus::KEY_SENT,
            PurchaseOrderStatus::KEY_PARTIALLY_RECEIVED,
        ],
        PurchaseOrderStatus::KEY_CANCELLED => [
            PurchaseOrderStatus::KEY_DRAFT,
            PurchaseOrderStatus::KEY_SENT,
        ],
    ];

    /**
     * Compare and swap: only succeeds if the order is still in an allowed status.
     *
     * @param  array<string, mixed>  $extra
     */
    public function to(PurchaseOrder $order, string $target, User $actor, array $extra = []): PurchaseOrder
    {
        $from = array_map(
            fn (string $key): int => PurchaseOrderStatus::idForKey($key),
            self::ALLOWED[$target] ?? []
        );

        $changed = PurchaseOrder::query()
            ->whereKey($order->getKey())
            ->whereIn('status_id', $from)
            ->update([
                'status_id' => PurchaseOrderStatus::idForKey($target),
                'updated_by' => $actor->id,
            ] + $extra);

        if ($changed === 0) {
            throw ValidationException::withMessages([
                'status' => 'That change is not allowed for this purchase order.',
            ]);
        }

        return $order->refresh();
    }

    public function assertSendable(PurchaseOrder $order): void
    {
        if (! $order->items()->exists()) {
            throw ValidationException::withMessages(['items' => 'Add at least one line before sending.']);
        }

        if ($order->supplier?->is_active !== true) {
            throw ValidationException::withMessages(['supplier' => 'The supplier is inactive.']);
        }

        if (filter_var($order->supplier->email, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages(['supplier' => 'The supplier has no valid email address.']);
        }
    }

    public function requiresSecondApprover(PurchaseOrder $order): bool
    {
        return (float) $order->total_amount > (float) config('purchasing.approval_threshold', 5000);
    }

    /**
     * The buyer and the creator both count as the requester, so changing
     * buyer_id cannot be used to approve your own order.
     */
    public function isRequester(PurchaseOrder $order, User $actor): bool
    {
        return in_array($actor->id, [(int) $order->buyer_id, (int) $order->created_by], true);
    }

    /**
     * Segregation of duties (ISO 27001 A.5.3).
     */
    public function assertApproval(PurchaseOrder $order, User $actor): void
    {
        if (! $this->requiresSecondApprover($order)) {
            return;
        }

        if ($this->isRequester($order, $actor)) {
            throw ValidationException::withMessages(['approval' => 'This order needs approval from a second person.']);
        }

        if (! $actor->can('approve purchase order')) {
            throw ValidationException::withMessages(['approval' => 'You cannot approve an order of this value.']);
        }
    }
}