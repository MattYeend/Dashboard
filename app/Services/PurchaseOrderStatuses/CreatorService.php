<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrderStatuses;

use App\Actions\CreateResource;
use App\Models\Log;
use App\Models\PurchaseOrderStatus;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Database\Eloquent\ModelNotFoundException;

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
     * Create a new purchase order status.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ModelNotFoundException
     */
    public function create(array $data, int $createdBy): PurchaseOrderStatus
    {
        $actor = User::findOrFail($createdBy);

        return $this->createResource->handle(
            $data,
            function (array $data) use ($createdBy, $actor): PurchaseOrderStatus {
                $purchaseOrderStatusData = $this->dataPreparation->prepareForCreation($data);

                $newPurchaseOrderStatus = PurchaseOrderStatus::create($purchaseOrderStatusData);

                $newPurchaseOrderStatus->forceFill([
                    'created_by' => $createdBy,
                ])->save();

                $this->auditLogService->record(
                    Log::ACTION_CREATE_PURCHASE_ORDER_STATUS,
                    $actor,
                    $newPurchaseOrderStatus,
                    ['after' => $this->auditLogService->snapshot($newPurchaseOrderStatus)],
                );

                return $newPurchaseOrderStatus;
            });
    }
}
