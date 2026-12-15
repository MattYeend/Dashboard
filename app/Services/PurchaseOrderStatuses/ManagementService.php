<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrderStatuses;

use App\Http\Requests\PurchaseOrderStatuses\ImportPurchaseOrderStatusRequest;
use App\Http\Requests\PurchaseOrderStatuses\StorePurchaseOrderStatusRequest;
use App\Http\Requests\PurchaseOrderStatuses\UpdatePurchaseOrderStatusRequest;
use App\Models\PurchaseOrderStatus;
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
    ) {}

    /**
     * Create a new purchase order status.
     */
    public function store(StorePurchaseOrderStatusRequest $request): PurchaseOrderStatus
    {
        return $this->creator->create(
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Update an existing purchase order status.
     */
    public function update(UpdatePurchaseOrderStatusRequest $request, PurchaseOrderStatus $purchaseOrderStatus): PurchaseOrderStatus
    {
        return $this->updater->update(
            $purchaseOrderStatus,
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Soft delete a purchase order status.
     */
    public function destroy(PurchaseOrderStatus $purchaseOrderStatus, User $actor): void
    {
        $this->destructor->delete($purchaseOrderStatus, $actor->id);
    }

    /**
     * Restore a soft-deleted purchase order status.
     */
    public function restore(int $id, User $actor): PurchaseOrderStatus
    {
        $purchaseOrderStatus = PurchaseOrderStatus::onlyTrashed()->findOrFail($id);

        return $this->restorer->restore($purchaseOrderStatus, $actor->id);
    }

    /**
     * Force delete a purchase order status, permanently removing it from the database.
     */
    public function forceDelete(int $id, User $actor): void
    {
        $purchaseOrderStatus = PurchaseOrderStatus::onlyTrashed()->findOrFail($id);

        $this->destructor->forceDelete($purchaseOrderStatus, $actor->id);
    }

    /**
     * Bulk restore purchase order statuses.
     *
     * @param  array<int, int>  $ids
     * @return array{restored: array<int, int>, skipped: array<int, int>}
     */
    public function bulkRestore(
        array $ids,
        User $actor,
        callable $authoriseCallback
    ): array {
        $requestedIds = collect($ids)->unique()->values();

        $purchaseOrderStatusesById = PurchaseOrderStatus::onlyTrashed()
            ->whereIn('id', $requestedIds)
            ->get()
            ->keyBy('id');

        $restored = [];
        $skipped = [];

        foreach ($requestedIds as $id) {
            $purchaseOrderStatus = $purchaseOrderStatusesById->get($id);

            if ($purchaseOrderStatus === null) {
                $skipped[] = $id;

                continue;
            }

            $authoriseCallback($purchaseOrderStatus);

            $this->restorer->restore($purchaseOrderStatus, $actor->id);

            $restored[] = $purchaseOrderStatus->id;
        }

        return [
            'restored' => $restored,
            'skipped' => $skipped,
        ];
    }

    /**
     * Bulk soft delete purchase order statuses.
     *
     * @param  array<int, int>  $ids
     * @return array{deleted: array<int, int>, skipped: array<int, int>}
     */
    public function bulkDelete(
        array $ids,
        User $actor,
        callable $authoriseCallback
    ): array {
        $requestedIds = collect($ids)->unique()->values();

        $purchaseOrderStatusesById = PurchaseOrderStatus::whereIn('id', $requestedIds)->get()->keyBy('id');

        $deleted = [];
        $skipped = [];

        foreach ($requestedIds as $id) {
            $purchaseOrderStatus = $purchaseOrderStatusesById->get($id);

            if ($purchaseOrderStatus === null) {
                $skipped[] = $id;

                continue;
            }

            $authoriseCallback($purchaseOrderStatus);

            $this->destructor->delete($purchaseOrderStatus, $actor->id);

            $deleted[] = $purchaseOrderStatus->id;
        }

        return [
            'deleted' => $deleted,
            'skipped' => $skipped,
        ];
    }

    /**
     * Import purchase order statuses from an uploaded file.
     *
     * @return array{imported: int, skipped: array<int, array{row: int, reason: string}>}
     */
    public function import(ImportPurchaseOrderStatusRequest $request): array
    {
        return $this->importer->import(
            $request->file('file'),
            $request->user()->id
        );
    }

    /**
     * Export purchase order statuses matching the given filters as a CSV download.
     *
     * @param  array<string, mixed>  $filters
     */
    public function export(array $filters): StreamedResponse
    {
        return $this->exporter->export($filters);
    }

    /**
     * Expose the importer service for controller-level preview/commit actions.
     */
    public function importer(): ImporterService
    {
        return $this->importer;
    }
}
