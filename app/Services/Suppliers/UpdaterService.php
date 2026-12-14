<?php

declare(strict_types=1);

namespace App\Services\Suppliers;

use App\Actions\UpdateResource;
use App\Models\Log;
use App\Models\Supplier;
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
    ) {}

    /**
     * Update an existing supplier.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     */
    public function update(
        Supplier $supplier,
        array $data,
        int $updatedBy
    ): Supplier {
        // Second layer: Super Admin bypasses the policy through Gate::before.
        if (! $this->activeChecker->isEditable($supplier)) {
            throw new AuthorizationException('Deleted suppliers cannot be edited.');
        }

        $actor = User::findOrFail($updatedBy);

        $before = $this->auditLogService->snapshot($supplier);

        return $this->updateResource->handle(
            $supplier,
            $this->dataPreparation->prepareForUpdate($data),
            function (Supplier $supplier) use ($actor, $before, $updatedBy): void {
                $supplier->forceFill([
                    'updated_by' => $updatedBy,
                ])->save();

                $fresh = $supplier->fresh();

                $this->auditLogService->record(
                    Log::ACTION_UPDATE_SUPPLIER,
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
