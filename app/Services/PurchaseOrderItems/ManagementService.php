<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrderItems;

use App\Http\Requests\PurchaseOrderItems\ImportPurchaseOrderItemRequest;
use App\Http\Requests\PurchaseOrderItems\StorePurchaseOrderItemRequest;
use App\Http\Requests\PurchaseOrderItems\UpdatePurchaseOrderItemRequest;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManagementService
{
    /**
     * Inject the required services into the management service.
     */
    public function __construct(
        protected readonly CreatorService $creator,
        protected readonly UpdaterService $updater,
        protected readonly DeleterService $destructor,
        protected readonly RestorerService $restorer,
        protected readonly ImporterService $importer,
        protected readonly ExporterService $exporter,
        protected readonly ActiveCheckerService $activeChecker,
    ) {}

    /**
     * Create a new purchase order item on the purchase order.
     */
    public function store(
        StorePurchaseOrderItemRequest $request,
        PurchaseOrder $purchaseOrder
    ): PurchaseOrderItem {
        return $this->creator->create(
            $purchaseOrder,
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Update an existing purchase order item.
     */
    public function update(
        UpdatePurchaseOrderItemRequest $request,
        PurchaseOrderItem $purchaseOrderItem
    ): PurchaseOrderItem {
        return $this->updater->update(
            $purchaseOrderItem,
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Soft delete a purchase order item.
     */
    public function destroy(
        PurchaseOrderItem $purchaseOrderItem,
        User $actor
    ): void {
        $this->destructor->delete($purchaseOrderItem, $actor->id);
    }

    /**
     * Restore a soft-deleted purchase order item.
     */
    public function restore(
        PurchaseOrderItem $purchaseOrderItem,
        User $actor
    ): PurchaseOrderItem {
        return $this->restorer->restore($purchaseOrderItem, $actor->id);
    }

    /**
     * Force delete a purchase order item, permanently removing it from the database.
     */
    public function forceDelete(
        PurchaseOrderItem $purchaseOrderItem,
        User $actor
    ): void {
        $this->destructor->forceDelete($purchaseOrderItem, $actor->id);
    }

    /**
     * Bulk restore purchase order items on a purchase order.
     *
     * @param  array<int, int>  $ids
     * @return array{restored: array<int, int>, skipped: array<int, int>}
     */
    public function bulkRestore(
        PurchaseOrder $purchaseOrder,
        array $ids,
        User $actor,
        callable $authoriseCallback
    ): array {
        $requestedIds = collect($ids)->unique()->values();

        $items = PurchaseOrderItem::onlyTrashed()
            ->where('purchase_order_id', $purchaseOrder->id)
            ->whereIn('id', $requestedIds)
            ->orderBy('id')
            ->get();

        $restored = [];

        foreach ($items as $purchaseOrderItem) {
            /** @var PurchaseOrderItem $purchaseOrderItem */
            $authoriseCallback($purchaseOrderItem);
            $this->restorer->restore($purchaseOrderItem, $actor->id);
            $restored[] = $purchaseOrderItem->id;
        }

        return [
            'restored' => $restored,
            'skipped' => $requestedIds
                ->diff($items->pluck('id'))
                ->values()
                ->all(),
        ];
    }

    /**
     * Bulk soft delete purchase order items on a purchase order. Lines that
     * cannot be deleted (received stock) are skipped.
     *
     * @param  array<int, int>  $ids
     * @return array{deleted: array<int, int>, skipped: array<int, int>}
     */
    public function bulkDelete(
        PurchaseOrder $purchaseOrder,
        array $ids,
        User $actor,
        callable $authoriseCallback
    ): array {
        $requestedIds = collect($ids)->unique()->values();

        $items = PurchaseOrderItem::query()
            ->where('purchase_order_id', $purchaseOrder->id)
            ->whereIn('id', $requestedIds)
            ->orderBy('id')
            ->get();

        $deleted = [];

        foreach ($items as $purchaseOrderItem) {
            /** @var PurchaseOrderItem $purchaseOrderItem */
            if (! $this->activeChecker->canBeDeleted($purchaseOrderItem)) {
                continue;
            }

            $authoriseCallback($purchaseOrderItem);
            $this->destructor->delete($purchaseOrderItem, $actor->id);
            $deleted[] = $purchaseOrderItem->id;
        }

        return [
            'deleted' => $deleted,
            'skipped' => $requestedIds
                ->diff($deleted)
                ->values()
                ->all(),
        ];
    }

    /**
     * Import purchase order items from an uploaded file.
     *
     * @return array{imported: int, skipped: array<int, array{row: int, reason: string}>}
     */
    public function import(
        ImportPurchaseOrderItemRequest $request,
        PurchaseOrder $purchaseOrder
    ): array {
        return $this->importer->import(
            $request->file('file'),
            $purchaseOrder,
            $request->user()->id
        );
    }

    /**
     * Export the lines of a purchase order as a CSV download.
     *
     * @param  array<string, mixed>  $filters
     */
    public function export(User $actor, PurchaseOrder $purchaseOrder, array $filters): StreamedResponse
    {
        return $this->exporter->export($actor, $purchaseOrder, $filters);
    }

    /**
     * Expose the importer service, bound to one purchase order, for
     * controller-level import actions (preview/commit) that operate
     * outside the request-driven import().
     */
    public function importer(PurchaseOrder $purchaseOrder): ImporterService
    {
        return $this->importer->forPurchaseOrder($purchaseOrder);
    }
}
