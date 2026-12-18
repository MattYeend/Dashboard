<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Actions\CreateResource;
use App\Models\Log;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\AuditLogService;

class CreatorService
{
    /**
     * Inject the required services into the creator service.
     */
    public function __construct(
        protected readonly DataPreparationService $dataPreparation,
        protected readonly AuditLogService $auditLogService,
        protected readonly CreateResource $createResource,
    ) {}

    /**
     * Create a new purchase order.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, int $createdBy): PurchaseOrder
    {
        $actor = User::findOrFail($createdBy);

        return $this->createResource->handle(
            $data,
            function (array $data) use ($createdBy, $actor): PurchaseOrder {
                $purchaseOrder = PurchaseOrder::create(
                    $this->dataPreparation->prepareForCreation($data)
                );

                $purchaseOrder->forceFill([
                    'created_by' => $createdBy,
                ])->save();

                $this->auditLogService->record(
                    Log::ACTION_CREATE_PURCHASE_ORDER,
                    $actor,
                    $purchaseOrder,
                    ['after' => $this->auditLogService->snapshot($purchaseOrder)],
                );

                return $purchaseOrder;
            });
    }
}
