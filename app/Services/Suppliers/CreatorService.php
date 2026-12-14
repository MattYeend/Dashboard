<?php

declare(strict_types=1);

namespace App\Services\Suppliers;

use App\Actions\CreateResource;
use App\Models\Log;
use App\Models\Supplier;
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
     * Create a new supplier.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, int $createdBy): Supplier
    {
        $actor = User::findOrFail($createdBy);

        return $this->createResource->handle(
            $data,
            function (array $data) use ($createdBy, $actor): Supplier {
                $supplier = Supplier::create(
                    $this->dataPreparation->prepareForCreation($data)
                );

                $supplier->forceFill([
                    'created_by' => $createdBy,
                ])->save();

                $this->auditLogService->record(
                    Log::ACTION_CREATE_SUPPLIER,
                    $actor,
                    $supplier,
                    ['after' => $this->auditLogService->snapshot($supplier)],
                );

                return $supplier;
            });
    }
}
