<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrderStatuses;

use App\Actions\DeleteResource;
use App\Models\Log;
use App\Models\PurchaseOrderStatus;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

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
     * Soft delete a purchase order status.
     *
     * @throws AuthorizationException
     * @throws \Exception
     */
    public function delete(
        PurchaseOrderStatus $purchaseOrderStatus,
        int $deletedBy,
        ?User $actor = null
    ): bool {
        if (! $this->activeChecker->canBeDeleted($purchaseOrderStatus)) {
            throw new AuthorizationException('System statuses cannot be deleted.');
        }

        $actor ??= User::findOrFail($deletedBy);

        return $this->deleteResource->handle(
            $purchaseOrderStatus,
            function (PurchaseOrderStatus $purchaseOrderStatus) use ($actor, $deletedBy): void {
                $purchaseOrderStatus->deleted_by = $deletedBy;
                $purchaseOrderStatus->deleted_at = now();
                $purchaseOrderStatus->save();

                $this->auditLogService->record(
                    Log::ACTION_DELETE_PURCHASE_ORDER_STATUS,
                    $actor,
                    $purchaseOrderStatus,
                    ['before' => $this->auditLogService->snapshot($purchaseOrderStatus)],
                );
            });
    }

    /**
     * Force delete a purchase order status (permanent deletion).
     *
     * Only a trashed status can reach this, and a system status can never
     * be trashed, so no system guard is needed here.
     *
     * @throws \Exception
     */
    public function forceDelete(
        PurchaseOrderStatus $purchaseOrderStatus,
        int $deletedBy
    ): bool {
        $actor = User::findOrFail($deletedBy);

        return $this->deleteResource->forceHandle(
            $purchaseOrderStatus,
            function (PurchaseOrderStatus $purchaseOrderStatus) use ($actor): void {
                $this->auditLogService->record(
                    Log::ACTION_FORCE_DELETE_PURCHASE_ORDER_STATUS,
                    $actor,
                    $purchaseOrderStatus,
                    ['before' => $this->auditLogService->snapshot($purchaseOrderStatus)],
                );
            });
    }

    /**
     * Delete multiple purchase order statuses.
     *
     * Each status is routed through delete(), so the system status guard
     * applies to every item.
     *
     * @param  array<int, int>  $purchaseOrderStatusIds
     *
     * @throws \Exception
     */
    public function deleteMultiple(
        array $purchaseOrderStatusIds,
        int $deletedBy
    ): int {
        $count = 0;

        DB::transaction(function () use ($purchaseOrderStatusIds, $deletedBy, &$count) {
            $actor = User::findOrFail($deletedBy);
            $purchaseOrderStatuses = PurchaseOrderStatus::whereIn('id', $purchaseOrderStatusIds)->get();

            foreach ($purchaseOrderStatuses as $purchaseOrderStatus) {
                if ($this->delete($purchaseOrderStatus, $deletedBy, $actor)) {
                    $count++;
                }
            }
        });

        return $count;
    }
}
