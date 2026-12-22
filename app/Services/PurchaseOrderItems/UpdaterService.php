<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrderItems;

use App\Actions\UpdateResource;
use App\Models\Log;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\PurchaseOrders\ActiveCheckerService as PurchaseOrderActiveCheckerService;
use App\Services\PurchaseOrders\TotalsService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdaterService
{
    /**
     * Inject the required services into the updater service.
     */
    public function __construct(
        protected readonly DataPreparationService $dataPreparation,
        protected readonly AuditLogService $auditLogService,
        protected readonly UpdateResource $updateResource,
        protected readonly ActiveCheckerService $activeChecker,
        protected readonly PurchaseOrderActiveCheckerService $orderChecker,
        protected readonly TotalsService $totals,
    ) {}

    /**
     * Update an existing purchase order item.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     * @throws \Exception
     */
    public function update(
        PurchaseOrderItem $purchaseOrderItem,
        array $data,
        int $updatedBy
    ): PurchaseOrderItem {
        $actor = User::findOrFail($updatedBy);
        $payload = $this->dataPreparation->prepareForUpdate($data);

        return DB::transaction(function () use ($purchaseOrderItem, $payload, $actor, $updatedBy): PurchaseOrderItem {
            $this->orderChecker->lockEditableOrder($purchaseOrderItem->purchase_order_id);

            $purchaseOrderItem = PurchaseOrderItem::query()
                ->whereKey($purchaseOrderItem->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertEditable($purchaseOrderItem);

            if ($this->productHasChanged($purchaseOrderItem, $payload)) {
                $payload = $this->dataPreparation->snapshotFromProduct($payload);
            }

            $merged = array_merge(
                $purchaseOrderItem->only(['quantity', 'unit_price', 'tax_rate']),
                array_intersect_key($payload, array_flip(['quantity', 'unit_price', 'tax_rate'])),
            );

            $this->assertQuantityCoversReceived($purchaseOrderItem, $merged['quantity']);

            $totals = $this->dataPreparation->calculateTotals(
                $merged['quantity'],
                $merged['unit_price'],
                $merged['tax_rate'],
            );

            $before = $this->auditLogService->snapshot($purchaseOrderItem);

            $updated = $this->updateResource->handle(
                $purchaseOrderItem,
                $payload,
                function (PurchaseOrderItem $purchaseOrderItem) use ($actor, $before, $totals, $updatedBy): void {
                    $purchaseOrderItem->forceFill([
                        'line_total' => $totals['line_total'],
                        'line_tax' => $totals['line_tax'],
                        'updated_by' => $updatedBy,
                    ])->save();

                    $fresh = $purchaseOrderItem->fresh();

                    $this->auditLogService->record(
                        Log::ACTION_UPDATE_PURCHASE_ORDER_ITEM,
                        $actor,
                        $fresh,
                        [
                            'before' => $before,
                            'after' => $this->auditLogService->snapshot($fresh),
                        ],
                    );
                });

            $this->totals->recalculateForItem($updated);

            return $updated;
        });
    }

    /**
     * Only active lines on an active purchase order can be edited.
     *
     * @throws AuthorizationException
     */
    private function assertEditable(PurchaseOrderItem $purchaseOrderItem): void
    {
        if (! $this->activeChecker->canBeModified($purchaseOrderItem)) {
            throw new AuthorizationException(
                'This purchase order item cannot be edited because it or its purchase order has been deleted.'
            );
        }
    }

    /**
     * Whether the request points the line at a different product.
     *
     * Unlinking a product (null) keeps the existing snapshot.
     *
     * @param  array<string, mixed>  $payload
     */
    private function productHasChanged(PurchaseOrderItem $purchaseOrderItem, array $payload): bool
    {
        return array_key_exists('product_id', $payload)
            && $payload['product_id'] !== null
            && $payload['product_id'] !== $purchaseOrderItem->product_id;
    }

    /**
     * The ordered quantity can never drop below what has been received.
     *
     * @throws ValidationException
     */
    private function assertQuantityCoversReceived(PurchaseOrderItem $purchaseOrderItem, mixed $quantity): void
    {
        if ((float) $quantity < (float) ($purchaseOrderItem->quantity_received ?? 0)) {
            throw ValidationException::withMessages([
                'quantity' => "The quantity cannot be lower than the {$purchaseOrderItem->quantity_received} already received.",
            ]);
        }
    }
}
