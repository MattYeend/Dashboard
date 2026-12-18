<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Actions\DeleteResource;
use App\Models\Log;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Auth\Access\AuthorizationException;

class DeleterService
{
    /**
     * Inject the required services into the deleter service.
     */
    public function __construct(
        protected readonly AuditLogService $auditLogService,
        protected readonly ActiveCheckerService $activeChecker,
        protected readonly DeleteResource $deleteResource,
    ) {}

    /**
     * Soft delete a purchase order. Only Draft or Cancelled orders can be deleted.
     *
     * @throws AuthorizationException
     */
    public function delete(PurchaseOrder $purchaseOrder, int $deletedBy): bool
    {
        // Second layer: Super Admin bypasses the policy through Gate::before.
        if (! $this->activeChecker->canBeDeleted($purchaseOrder)) {
            throw new AuthorizationException('Only draft or cancelled purchase orders can be deleted.');
        }

        $actor = User::findOrFail($deletedBy);

        return $this->deleteResource->handle(
            $purchaseOrder,
            function (PurchaseOrder $purchaseOrder) use ($actor, $deletedBy): void {
                $purchaseOrder->deleted_by = $deletedBy;
                $purchaseOrder->deleted_at = now();
                $purchaseOrder->save();

                $this->auditLogService->record(
                    Log::ACTION_DELETE_PURCHASE_ORDER,
                    $actor,
                    $purchaseOrder,
                    ['before' => $this->auditLogService->snapshot($purchaseOrder)],
                );
            });
    }

    /**
     * Force delete a purchase order (permanent deletion).
     */
    public function forceDelete(PurchaseOrder $purchaseOrder, int $deletedBy): bool
    {
        $actor = User::findOrFail($deletedBy);

        return $this->deleteResource->forceHandle(
            $purchaseOrder,
            function (PurchaseOrder $purchaseOrder) use ($actor): void {
                $this->auditLogService->record(
                    Log::ACTION_FORCE_DELETE_PURCHASE_ORDER,
                    $actor,
                    $purchaseOrder,
                    ['before' => $this->auditLogService->snapshot($purchaseOrder)],
                );
            });
    }
}
