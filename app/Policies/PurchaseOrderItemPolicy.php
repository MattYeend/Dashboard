<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Services\PurchaseOrderItems\PolicyAuthorisationService;

class PurchaseOrderItemPolicy
{
    /**
     * Inject the required services into the policy.
     */
    public function __construct(
        protected PolicyAuthorisationService $authorisationService
    ) {}

    /**
     * Determine whether the user can view any purchase order items.
     */
    public function viewAny(User $user): bool
    {
        return $this->authorisationService->canViewAny($user);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, PurchaseOrderItem $purchaseOrderItem): bool
    {
        return $this->authorisationService->canView($user, $purchaseOrderItem);
    }

    /**
     * Determine whether the user can create purchase order items.
     */
    public function create(User $user): bool
    {
        return $this->authorisationService->canCreate($user);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, PurchaseOrderItem $purchaseOrderItem): bool
    {
        return $this->authorisationService->canUpdate($user, $purchaseOrderItem);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, PurchaseOrderItem $purchaseOrderItem): bool
    {
        return $this->authorisationService->canDelete($user, $purchaseOrderItem);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, PurchaseOrderItem $purchaseOrderItem): bool
    {
        return $this->authorisationService->canRestore($user, $purchaseOrderItem);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, PurchaseOrderItem $purchaseOrderItem): bool
    {
        return $this->authorisationService->canForceDelete($user, $purchaseOrderItem);
    }

    /**
     * Determine whether the user can bulk delete purchase order items.
     */
    public function bulkDelete(User $user): bool
    {
        return $this->authorisationService->canBulkDelete($user);
    }

    /**
     * Determine whether the user can bulk restore purchase order items.
     */
    public function bulkRestore(User $user): bool
    {
        return $this->authorisationService->canBulkRestore($user);
    }

    /**
     * Determine whether the user can import purchase order items.
     */
    public function import(User $user): bool
    {
        return $this->authorisationService->canImport($user);
    }

    /**
     * Determine whether the user can export purchase order items.
     */
    public function export(User $user): bool
    {
        return $this->authorisationService->canExport($user);
    }
}
