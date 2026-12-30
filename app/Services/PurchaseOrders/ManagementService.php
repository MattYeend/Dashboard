<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Http\Requests\PurchaseOrders\ImportPurchaseOrderRequest;
use App\Http\Requests\PurchaseOrders\StorePurchaseOrderRequest;
use App\Http\Requests\PurchaseOrders\UpdatePurchaseOrderRequest;
use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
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
     * Create a new purchase order.
     */
    public function store(StorePurchaseOrderRequest $request): PurchaseOrder
    {
        return $this->creator->create(
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Update an existing purchase order.
     */
    public function update(UpdatePurchaseOrderRequest $request, PurchaseOrder $purchaseOrder): PurchaseOrder
    {
        return $this->updater->update(
            $purchaseOrder,
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Refuse the edit form for an order that is no longer editable.
     *
     * A super admin gate bypass skips the policy, so the workflow rule is
     * enforced here as well. A sent order is a commitment and must not change.
     *
     * @throws AuthorizationException
     */
    public function assertEditable(PurchaseOrder $purchaseOrder): void
    {
        if (! $this->activeChecker->isEditable($purchaseOrder)) {
            throw new AuthorizationException('This purchase order can no longer be edited.');
        }
    }

    /**
     * Whether the user can edit the order, including its workflow status.
     */
    public function canEdit(User $actor, PurchaseOrder $purchaseOrder): bool
    {
        return $actor->can('update', $purchaseOrder)
            && $this->activeChecker->isEditable($purchaseOrder);
    }

    /**
     * Soft delete a purchase order.
     */
    public function destroy(PurchaseOrder $purchaseOrder, User $actor): void
    {
        $this->destructor->delete($purchaseOrder, $actor->id);
    }

    /**
     * Restore a soft-deleted purchase order.
     */
    public function restore(PurchaseOrder $purchaseOrder, User $actor): PurchaseOrder
    {
        return $this->restorer->restore($purchaseOrder, $actor->id);
    }

    /**
     * Permanently delete a purchase order.
     */
    public function forceDelete(PurchaseOrder $purchaseOrder, User $actor): void
    {
        $this->destructor->forceDelete($purchaseOrder, $actor->id);
    }

    /**
     * Bulk restore purchase-orders. All or nothing if any one is not authorised.
     *
     * @param  array<int, int>  $ids
     * @return array{restored: array<int, int>, skipped: array<int, int>}
     */
    public function bulkRestore(array $ids, User $actor, callable $authoriseCallback): array
    {
        return DB::transaction(function () use ($ids, $actor, $authoriseCallback): array {
            $requestedIds = collect($ids)->map(fn ($id): int => (int) $id)->unique()->values();

            /** @var Collection<int, PurchaseOrder> $purchaseOrders */
            $purchaseOrders = PurchaseOrder::onlyTrashed()
                ->whereIn('id', $requestedIds)
                ->orderBy('id')
                ->get();

            foreach ($purchaseOrders as $purchaseOrder) {
                $authoriseCallback($purchaseOrder);
                $this->restorer->restore($purchaseOrder, $actor->id);
            }

            return [
                'restored' => $purchaseOrders->modelKeys(),
                'skipped' => $requestedIds->diff($purchaseOrders->modelKeys())->values()->all(),
            ];
        });
    }

    /**
     * Bulk soft delete purchase-orders. All or nothing if any one is not authorised.
     *
     * @param  array<int, int>  $ids
     * @return array{deleted: array<int, int>, skipped: array<int, int>}
     */
    public function bulkDelete(array $ids, User $actor, callable $authoriseCallback): array
    {
        return DB::transaction(function () use ($ids, $actor, $authoriseCallback): array {
            $requestedIds = collect($ids)->map(fn ($id): int => (int) $id)->unique()->values();

            /** @var Collection<int, PurchaseOrder> $purchaseOrders */
            $purchaseOrders = PurchaseOrder::query()
                ->whereIn('id', $requestedIds)
                ->orderBy('id')
                ->get();

            foreach ($purchaseOrders as $purchaseOrder) {
                $authoriseCallback($purchaseOrder);
                $this->destructor->delete($purchaseOrder, $actor->id);
            }

            return [
                'deleted' => $purchaseOrders->modelKeys(),
                'skipped' => $requestedIds->diff($purchaseOrders->modelKeys())->values()->all(),
            ];
        });
    }

    /**
     * Import purchase orders from an uploaded file.
     *
     * @return array{imported: int, skipped: array<int, array{row: int, reason: string}>}
     */
    public function import(ImportPurchaseOrderRequest $request): array
    {
        return $this->importer->import(
            $request->file('file'),
            $request->user()->id
        );
    }

    /**
     * Export purchase orders matching the given filters as a CSV download.
     *
     * @param  array<string, mixed>  $filters
     */
    public function export(array $filters, User $actor): StreamedResponse
    {
        return $this->exporter->export($filters, $actor);
    }

    /**
     * Expose the importer service for the preview and commit actions.
     */
    public function importer(): ImporterService
    {
        return $this->importer;
    }
}
