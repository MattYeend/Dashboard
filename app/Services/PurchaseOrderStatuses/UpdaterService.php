<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrderStatuses;

use App\Actions\UpdateResource;
use App\Models\Log;
use App\Models\PurchaseOrderStatus;
use App\Models\User;
use App\Services\AuditLogService;

class UpdaterService
{
    /**
     * Inject the required services into the updater service.
     */
    public function __construct(
        protected readonly DataPreparationService $dataPreparation,
        protected readonly AuditLogService $auditLogService,
        protected readonly UpdateResource $updateResource,
    ) {}

    /**
     * Update an existing purchase order status.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws \Exception
     */
    public function update(
        PurchaseOrderStatus $purchaseOrderStatus,
        array $data,
        int $updatedBy
    ): PurchaseOrderStatus {
        $actor = User::findOrFail($updatedBy);

        $before = $this->auditLogService->snapshot($purchaseOrderStatus);

        $purchaseOrderStatusData = $this->dataPreparation->prepareForUpdate($data, $purchaseOrderStatus);

        return $this->updateResource->handle(
            $purchaseOrderStatus,
            $purchaseOrderStatusData,
            function (PurchaseOrderStatus $purchaseOrderStatus) use ($actor, $before, $updatedBy): void {
                $purchaseOrderStatus->forceFill([
                    'updated_by' => $updatedBy,
                ])->save();

                $fresh = $purchaseOrderStatus->fresh();

                $this->auditLogService->record(
                    Log::ACTION_UPDATE_PURCHASE_ORDER_STATUS,
                    $actor,
                    $fresh,
                    [
                        'before' => $before,
                        'after' => $this->auditLogService->snapshot($fresh),
                    ],
                );
            });
    }
}
