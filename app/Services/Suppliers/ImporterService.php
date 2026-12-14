<?php

declare(strict_types=1);

namespace App\Services\Suppliers;

use App\Http\Requests\Suppliers\StoreSupplierRequest;
use App\Models\Log;
use App\Models\Supplier;
use App\Services\Concerns\ImportsViaPreview;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

/**
 * Handles the CSV preview and commit workflow for suppliers.
 */
class ImporterService
{
    use ImportsViaPreview;

    /**
     * Column headers that must be present in the uploaded CSV.
     *
     * @var array<int, string>
     */
    public const REQUIRED_COLUMNS = ['name'];

    /**
     * Column headers that are read when present. Anything else is ignored,
     * so a file can never set ids, ownership or audit columns.
     *
     * @var array<int, string>
     */
    public const OPTIONAL_COLUMNS = [
        'email',
        'phone',
        'website',
        'vat_number',
        'registration_number',
        'account_reference',
        'payment_terms_days',
        'currency',
        'is_active',
        'notes',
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
        return 'imports/suppliers';
    }

    /**
     * The audit action for this module's batch log entry.
     */
    protected function importAuditAction(): int
    {
        return Log::ACTION_IMPORT_SUPPLIER;
    }

    /**
     * Validate a single row, returning an error string or null if valid.
     *
     * @param  array<string, mixed>  $data
     */
    protected function validateRow(array $data): ?string
    {
        $columns = [...self::REQUIRED_COLUMNS, ...self::OPTIONAL_COLUMNS];

        $validator = Validator::make(
            $this->attributesFromRow($data),
            Arr::only((new StoreSupplierRequest)->rules(), $columns),
        );

        return $validator->fails() ? $validator->errors()->first() : null;
    }

    /**
     * Persist a single validated row as a new supplier.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $context
     */
    protected function persistRow(array $data, int $actorId, array $context = []): void
    {
        Supplier::create([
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

        if ($attributes['is_active'] === null) {
            unset($attributes['is_active']);
        } else {
            // An unrecognised value is left as it is, so validation rejects it.
            $attributes['is_active'] = filter_var(
                $attributes['is_active'],
                FILTER_VALIDATE_BOOLEAN,
                FILTER_NULL_ON_FAILURE
            ) ?? $attributes['is_active'];
        }

        return $attributes;
    }
}
