<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Actions\UpdateResource;
use App\Models\Log;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Auth\Access\AuthorizationException;

class UpdaterService
{
    /**
     * Inject the required services into the updater service.
     */
    public function __construct(
        protected readonly DataPreparationService $dataPreparation,
        protected readonly ActiveCheckerService $activeChecker,
        protected readonly AuditLogService $auditLogService,
        protected readonly UpdateResource $updateResource,
        protected readonly TotalsService $totals,
    ) {}

    /**
     * Update an existing purchase order. Only Draft orders can be edited.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     */
    public function update(
        PurchaseOrder $purchaseOrder,
        array $data,
        int $updatedBy
    ): PurchaseOrder {
        // Second layer: Super Admin bypasses the policy through Gate::before.
        if (! $this->activeChecker->isEditable($purchaseOrder)) {
            throw new AuthorizationException('Only draft purchase orders can be edited.');
        }

        $actor = User::findOrFail($updatedBy);

        $before = $this->auditLogService->snapshot($purchaseOrder);

        return $this->updateResource->handle(
            $purchaseOrder,
            $this->dataPreparation->prepareForUpdate($data, $purchaseOrder),
            function (PurchaseOrder $purchaseOrder) use ($actor, $before, $updatedBy): void {
                $purchaseOrder->forceFill([
                    'updated_by' => $updatedBy,
                ])->save();

                // The discount may have changed, so the totals are always rebuilt.
                $this->totals->recalculate($purchaseOrder);

                $fresh = $purchaseOrder->fresh();

                $this->auditLogService->record(
                    Log::ACTION_UPDATE_PURCHASE_ORDER,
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
