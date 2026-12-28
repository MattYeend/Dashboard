<?php

declare(strict_types=1);

namespace App\Services\Expenses;

use App\Http\Requests\Expenses\StoreExpenseRequest;
use App\Models\Log;
use App\Services\Concerns\ImportsViaPreview;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

/**
 * Handles the CSV preview and commit workflow for expenses.
 */
class ImporterService
{
    use ImportsViaPreview;

    /**
     * Column headers that must be present in the uploaded CSV.
     *
     * @var array<int, string>
     */
    public const REQUIRED_COLUMNS = [
        'description',
        'category',
        'incurred_on',
        'amount',
    ];

    /**
     * Column headers that are read when present. Anything else is ignored, so a
     * file can never set ids, status, totals, ownership or audit columns.
     *
     * @var array<int, string>
     */
    public const OPTIONAL_COLUMNS = [
        'supplier_id',
        'purchase_order_id',
        'tax_amount',
        'currency',
        'payment_method',
        'is_reimbursable',
    ];

    /**
     * Inject the required services into the importer service.
     */
    public function __construct(
        protected readonly CreatorService $creator,
    ) {}

    /**
     * The private-disk directory this module's uploads are stored under.
     */
    protected function importStoragePath(): string
    {
        return 'imports/expenses';
    }

    /**
     * The audit action for this module's batch log entry.
     */
    protected function importAuditAction(): int
    {
        return Log::ACTION_IMPORT_EXPENSE;
    }

    /**
     * Validate a single row with the same rules as a form submission,
     * including the tenant checks on supplier and purchase order.
     *
     * @param  array<string, mixed>  $data
     */
    protected function validateRow(array $data): ?string
    {
        $validator = Validator::make(
            $this->attributesFromRow($data),
            Arr::only(
                (new StoreExpenseRequest)->rules(),
                [...self::REQUIRED_COLUMNS, ...self::OPTIONAL_COLUMNS],
            ),
        );

        return $validator->fails() ? $validator->errors()->first() : null;
    }

    /**
     * Persist a single validated row. The importing user is the claimant.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $context
     */
    protected function persistRow(
        array $data,
        int $actorId,
        array $context = []
    ): void {
        $this->creator->persist($this->attributesFromRow($data), $actorId);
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

            // Undo the exporter's formula guard so values round trip.
            if (preg_match("/^'[=+\\-@]/", $value) === 1) {
                $value = substr($value, 1);
            }

            $attributes[$column] = $value === '' ? null : $value;
        }

        // Left blank means "use the default", not an invalid boolean.
        if ($attributes['is_reimbursable'] === null) {
            unset($attributes['is_reimbursable']);
        }

        if ($attributes['currency'] !== null) {
            $attributes['currency'] = strtoupper($attributes['currency']);
        }

        return $attributes;
    }
}
