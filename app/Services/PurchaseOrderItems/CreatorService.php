<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrderItems;

use App\Actions\CreateResource;
use App\Models\Log;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\PurchaseOrders\ActiveCheckerService as PurchaseOrderActiveCheckerService;
use App\Services\PurchaseOrders\TotalsService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

class CreatorService
{
    /**
     * Inject the required services into the creator service.
     */
    public function __construct(
        protected readonly DataPreparationService $dataPreparation,
        protected readonly AuditLogService $auditLogService,
        protected readonly CreateResource $createResource,
        protected readonly PurchaseOrderActiveCheckerService $orderChecker,
        protected readonly TotalsService $totals,
    ) {}

    /**
     * Create a new purchase order item on the given purchase order.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws ValidationException
     */
    public function create(PurchaseOrder $purchaseOrder, array $data, int $createdBy): PurchaseOrderItem
    {
        $this->orderChecker->assertLinesEditable($purchaseOrder);

        $actor = User::findOrFail($createdBy);

        $item = $this->createResource->handle(
            $data,
            function (array $data) use ($purchaseOrder, $createdBy, $actor): PurchaseOrderItem {
                $prepared = $this->dataPreparation->prepareForCreation($data, $purchaseOrder, $createdBy);

                $newItem = new PurchaseOrderItem($prepared['attributes']);
                $newItem->forceFill($prepared['system'])->save();

                $this->auditLogService->record(
                    Log::ACTION_CREATE_PURCHASE_ORDER_ITEM,
                    $actor,
                    $newItem,
                    ['after' => $this->auditLogService->snapshot($newItem)],
                );

                return $newItem;
            });

        $this->totals->recalculate($purchaseOrder);

        return $item;
    }
}