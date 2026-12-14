<?php

declare(strict_types=1);

namespace App\Services\Suppliers;

use App\Actions\DeleteResource;
use App\Models\Log;
use App\Models\Supplier;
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
     * Soft delete a supplier.
     *
     * @throws AuthorizationException
     */
    public function delete(Supplier $supplier, int $deletedBy): bool
    {
        if (! $this->activeChecker->canBeDeleted($supplier)) {
            throw new AuthorizationException('This supplier has already been deleted.');
        }

        $actor = User::findOrFail($deletedBy);

        return $this->deleteResource->handle(
            $supplier,
            function (Supplier $supplier) use ($actor, $deletedBy): void {
                $supplier->deleted_by = $deletedBy;
                $supplier->deleted_at = now();
                $supplier->save();

                $this->auditLogService->record(
                    Log::ACTION_DELETE_SUPPLIER,
                    $actor,
                    $supplier,
                    ['before' => $this->auditLogService->snapshot($supplier)],
                );
            });
    }

    /**
     * Force delete a supplier (permanent deletion).
     */
    public function forceDelete(Supplier $supplier, int $deletedBy): bool
    {
        $actor = User::findOrFail($deletedBy);

        return $this->deleteResource->forceHandle(
            $supplier,
            function (Supplier $supplier) use ($actor): void {
                $this->auditLogService->record(
                    Log::ACTION_FORCE_DELETE_SUPPLIER,
                    $actor,
                    $supplier,
                    ['before' => $this->auditLogService->snapshot($supplier)],
                );
            });
    }
}
