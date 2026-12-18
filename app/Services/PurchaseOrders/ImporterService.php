<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Http\Requests\PurchaseOrders\StorePurchaseOrderRequest;
use App\Models\Log;
use App\Models\PurchaseOrder;
use App\Services\Concerns\ImportsViaPreview;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

/**
 * Handles the CSV preview and commit workflow for purchase orders.
 */
class ImporterService
{
    use ImportsViaPreview;

    /**
     * Column headers that must be present in the uploaded CSV.
     *
     * @var array<int, string>
     */
    public const REQUIRED_COLUMNS = ['supplier_id', 'title'];

    /**
     * Column headers that are read when present. Anything else is ignored,
     * so a file can never set ids, status, amounts, ownership or audit columns.
     *
     * @var array<int, string>
     */
    public const OPTIONAL_COLUMNS = [
        'buyer_id',
        'description',
        'notes',
        'terms',
        'currency',
        'ordered_at',
        'expected_at',
    ];

    /**
     * Inject the required services into the importer service.
     */
    public function __construct(
        protected readonly DataPreparationService $dataPreparation,
    ) {}

    /**
     * The private-disk directory this module's uploads are stored under.
     */
    protected function importStoragePath(): string
    {
        return 'imports/purchase-orders';
    }

    /**
     * The audit action for this module's batch log entry.
     */
    protected function importAuditAction(): int
    {
        return Log::ACTION_IMPORT_PURCHASE_ORDER;
    }

    /**
     * Validate a single row, returning an error string or null if valid.
     *
     * The store request's rules are reused, so a row must pass exactly what a
     * form submission would, including the tenant checks on supplier and buyer.
     *
     * @param  array<string, mixed>  $data
     */
    protected function validateRow(array $data): ?string
    {
        $columns = [...self::REQUIRED_COLUMNS, ...self::OPTIONAL_COLUMNS];

        $validator = Validator::make(
            $this->attributesFromRow($data),
            Arr::only((new StorePurchaseOrderRequest)->rules(), $columns),
        );

        return $validator->fails() ? $validator->errors()->first() : null;
    }

    /**
     * Persist a single validated row as a new purchase order.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $context
     */
    protected function persistRow(array $data, int $actorId, array $context = []): void
    {
        PurchaseOrder::create([
            ...$this->dataPreparation->prepareForCreation($this->attributesFromRow($data)),
            'created_by' => $actorId,
        ]);
    }

    /**
     * Trim the allowed columns and convert empty strings to null.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributesFromRow(array $data): array
    {
        $attributes = [];

        foreach ([...self::REQUIRED_COLUMNS, ...self::OPTIONAL_COLUMNS] as $column) {
            $value = trim((string) ($data[$column] ?? ''));

            // Undo the exporter's formula guard, so +44 numbers round trip.
            if (preg_match("/^'[=+\\-@]/", $value) === 1) {
                $value = substr($value, 1);
            }

            $attributes[$column] = $value === '' ? null : $value;
        }

        if ($attributes['currency'] !== null) {
            $attributes['currency'] = strtoupper($attributes['currency']);
        }

        return $attributes;
    }
}
