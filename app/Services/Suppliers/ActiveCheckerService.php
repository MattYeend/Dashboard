<?php

declare(strict_types=1);

namespace App\Services\Suppliers;

use App\Models\Supplier;

class ActiveCheckerService
{
    /**
     * Check if the supplier is active (not soft-deleted).
     */
    public function isActive(Supplier $supplier): bool
    {
        return ! $supplier->trashed();
    }

    /**
     * Check if the supplier can be edited.
     */
    public function isEditable(Supplier $supplier): bool
    {
        return $this->isActive($supplier);
    }

    /**
     * Check if the supplier can be soft deleted.
     */
    public function canBeDeleted(Supplier $supplier): bool
    {
        return $this->isActive($supplier);
    }

    /**
     * Check if the supplier can be restored or force deleted.
     */
    public function canBeRestoredOrForceDeleted(Supplier $supplier): bool
    {
        return $supplier->trashed();
    }
}
