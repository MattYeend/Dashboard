<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReceivingService
{
    public function __construct(
        private readonly TransitionService $transitions,
        private readonly ActiveCheckerService $activeChecker,
    ) {}

    /**
     * @param  array<int|string, float|int|string>  $quantities  item id => quantity received now
     */
    public function receive(PurchaseOrder $order, array $quantities, User $actor): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $quantities, $actor): PurchaseOrder {
            $locked = PurchaseOrder::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if (! $this->activeChecker->isReceivable($locked)) {
                throw ValidationException::withMessages([
                    'status' => 'That change is not allowed for this purchase order.',
                ]);
            }

            $items = $locked->purchaseOrderItems()->lockForUpdate()->get()->keyBy('id');
            $receivedNow = 0;

            foreach ($quantities as $itemId => $quantity) {
                $item = ctype_digit((string) $itemId) ? $items->get((int) $itemId) : null;

                if ($item === null) {
                    throw ValidationException::withMessages(['items' => 'Unknown line.']);
                }

                // Whole hundredths avoid float drift.
                $now = (int) round((float) $quantity * 100);
                $total = (int) round((float) $item->quantity_received * 100) + $now;

                if ($now < 0 || $total > (int) round((float) $item->quantity * 100)) {
                    throw ValidationException::withMessages([
                        "items.{$itemId}" => 'Cannot receive more than was ordered.',
                    ]);
                }

                $receivedNow += $now;
                $item->forceFill(['quantity_received' => $total / 100])->save();
            }

            if ($receivedNow <= 0) {
                throw ValidationException::withMessages(['items' => 'Enter a quantity to receive.']);
            }

            $complete = $items->every(fn (PurchaseOrderItem $item): bool => (int) round((float) $item->quantity_received * 100)
                >= (int) round((float) $item->quantity * 100));

            return $this->transitions->to(
                $locked,
                $complete ? PurchaseOrderStatus::KEY_RECEIVED : PurchaseOrderStatus::KEY_PARTIALLY_RECEIVED,
                $actor,
                $complete ? ['received_at' => now()] : [],
            );
        });
    }
}
