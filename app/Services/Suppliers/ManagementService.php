<?php

declare(strict_types=1);

namespace App\Services\Suppliers;

use App\Http\Requests\Suppliers\ImportSupplierRequest;
use App\Http\Requests\Suppliers\StoreSupplierRequest;
use App\Http\Requests\Suppliers\UpdateSupplierRequest;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManagementService
{
    /**
     * Inject the required services into the management service.
     */
    public function __construct(
        protected readonly CreatorService $creator,
        protected readonly UpdaterService $updater,
        protected readonly DeleterService $destructor,
        protected readonly RestorerService $restorer,
        protected readonly ImporterService $importer,
        protected readonly ExporterService $exporter,
    ) {}

    /**
     * Create a new supplier.
     */
    public function store(StoreSupplierRequest $request): Supplier
    {
        return $this->creator->create(
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Update an existing supplier.
     */
    public function update(UpdateSupplierRequest $request, Supplier $supplier): Supplier
    {
        return $this->updater->update(
            $supplier,
            $request->validated(),
            $request->user()->id
        );
    }

    /**
     * Soft delete a supplier.
     */
    public function destroy(Supplier $supplier, User $actor): void
    {
        $this->destructor->delete($supplier, $actor->id);
    }

    /**
     * Restore a soft-deleted supplier.
     */
    public function restore(Supplier $supplier, User $actor): Supplier
    {
        return $this->restorer->restore($supplier, $actor->id);
    }

    /**
     * Permanently delete a supplier.
     */
    public function forceDelete(Supplier $supplier, User $actor): void
    {
        $this->destructor->forceDelete($supplier, $actor->id);
    }

    /**
     * Bulk restore suppliers. All or nothing if any one is not authorised.
     *
     * @param  array<int, int>  $ids
     * @return array{restored: array<int, int>, skipped: array<int, int>}
     */
    public function bulkRestore(array $ids, User $actor, callable $authoriseCallback): array
    {
        return DB::transaction(function () use ($ids, $actor, $authoriseCallback): array {
            $requestedIds = collect($ids)->map(fn ($id): int => (int) $id)->unique()->values();

            /** @var Collection<int, Supplier> $suppliers */
            $suppliers = Supplier::onlyTrashed()
                ->whereIn('id', $requestedIds)
                ->orderBy('id')
                ->get();

            foreach ($suppliers as $supplier) {
                $authoriseCallback($supplier);
                $this->restorer->restore($supplier, $actor->id);
            }

            return [
                'restored' => $suppliers->modelKeys(),
                'skipped' => $requestedIds->diff($suppliers->modelKeys())->values()->all(),
            ];
        });
    }

    /**
     * Bulk soft delete suppliers. All or nothing if any one is not authorised.
     *
     * @param  array<int, int>  $ids
     * @return array{deleted: array<int, int>, skipped: array<int, int>}
     */
    public function bulkDelete(array $ids, User $actor, callable $authoriseCallback): array
    {
        return DB::transaction(function () use ($ids, $actor, $authoriseCallback): array {
            $requestedIds = collect($ids)->map(fn ($id): int => (int) $id)->unique()->values();

            /** @var Collection<int, Supplier> $suppliers */
            $suppliers = Supplier::query()
                ->whereIn('id', $requestedIds)
                ->orderBy('id')
                ->get();

            foreach ($suppliers as $supplier) {
                $authoriseCallback($supplier);
                $this->destructor->delete($supplier, $actor->id);
            }

            return [
                'deleted' => $suppliers->modelKeys(),
                'skipped' => $requestedIds->diff($suppliers->modelKeys())->values()->all(),
            ];
        });
    }

    /**
     * Import suppliers from an uploaded file.
     *
     * @return array{imported: int, skipped: array<int, array{row: int, reason: string}>}
     */
    public function import(ImportSupplierRequest $request): array
    {
        return $this->importer->import(
            $request->file('file'),
            $request->user()->id
        );
    }

    /**
     * Export suppliers matching the given filters as a CSV download.
     *
     * @param  array<string, mixed>  $filters
     */
    public function export(array $filters, User $actor): StreamedResponse
    {
        return $this->exporter->export($filters, $actor);
    }

    /**
     * Expose the importer service for the preview and commit actions.
     */
    public function importer(): ImporterService
    {
        return $this->importer;
    }
}
