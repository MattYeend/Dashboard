<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderStatus;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class TransitionService
{
    /** @var array<string, array<int, string>> Target status => allowed source statuses. */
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
     * Move an order to the target status using a compare and swap update.
     *
     * @param  array<string, mixed>  $extra  Further columns to set, such as timestamps.
     *
     * @throws ValidationException
     */
    public function to(PurchaseOrder $order, string $target, User $actor, array $extra = []): PurchaseOrder
    {
        $from = array_map(
            fn (string $key): int => PurchaseOrderStatus::idForKey($key),
            self::ALLOWED[$target] ?? []
        );

        // The left hand side wins with "+", so $extra cannot override these keys.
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

    /**
     * Check the order has lines and an active supplier with a valid email.
     *
     * @throws ValidationException
     */
    public function assertSendable(PurchaseOrder $order): void
    {
        if (! $order->purchaseOrderItems()->exists()) {
            throw ValidationException::withMessages(['items' => 'Add at least one line before sending.']);
        }

        if ($order->supplier?->is_active !== true) {
            throw ValidationException::withMessages(['supplier' => 'The supplier is inactive.']);
        }

        if (filter_var($order->supplier->email, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages(['supplier' => 'The supplier has no valid email address.']);
        }
    }

    /**
     * Whether the order needs a second person to send it. The threshold is in
     * GBP, so orders in any other currency always need approval.
     */
    public function requiresSecondApprover(PurchaseOrder $order): bool
    {
        return strtoupper($order->currency ?? 'GBP') !== 'GBP'
            || (float) $order->total_amount > (float) config('purchasing.approval_threshold', 5000);
    }

    /**
     * Whether the user is the buyer or creator of the order.
     */
    public function isRequester(PurchaseOrder $order, User $actor): bool
    {
        return in_array($actor->id, [(int) $order->buyer_id, (int) $order->created_by], true);
    }

    /**
     * Enforce segregation of duties (ISO 27001 A.5.3).
     *
     * @throws ValidationException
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
