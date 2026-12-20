<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrderItems;

use App\Models\Log;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Concerns\ImportsViaPreview;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Handles CSV import of purchase order items into one purchase order, including
 * the preview/commit workflow (via ImportsViaPreview) alongside the
 * one-shot import() method.
 */
class ImporterService
{
    use ImportsViaPreview;

    /**
     * Column headers that must be present in the uploaded CSV.
     *
     * @var array<int, string>
     */
    protected const REQUIRED_COLUMNS = [
        'name',
        'quantity',
        'unit_price',
    ];

    /**
     * Column headers that may be present in the uploaded CSV.
     *
     * @var array<int, string>
     */
    protected const OPTIONAL_COLUMNS = [
        'position',
        'description',
        'unit',
        'tax_rate',
        'product_id',
    ];

    /**
     * The largest value the decimal(10, 2) columns can hold.
     */
    private const MAX_DECIMAL = 99999999.99;

    /**
     * The purchase order the imported lines are added to.
     */
    private ?PurchaseOrder $purchaseOrder = null;

    /**
     * Inject the required services into the importer service.
     */
    public function __construct(
        protected readonly AuditLogService $auditLogService,
        protected readonly DataPreparationService $dataPreparation,
    ) {}

    /**
     * Return an importer bound to one purchase order.
     *
     * Cloned so the shared service instance never carries one request's
     * purchase order into another.
     */
    public function forPurchaseOrder(PurchaseOrder $purchaseOrder): static
    {
        $importer = clone $this;
        $importer->purchaseOrder = $purchaseOrder;

        return $importer;
    }

    /**
     * The private-disk directory this module's uploads are stored under.
     */
    protected function importStoragePath(): string
    {
        return 'imports/purchase_order_items';
    }

    /**
     * The Log::ACTION_IMPORT_* constant for this module's batch log entry.
     */
    protected function importAuditAction(): int
    {
        return Log::ACTION_IMPORT_PURCHASE_ORDER_ITEM;
    }

    /**
     * Persist a single validated row as a new PurchaseOrderItem on the
     * purchase order this importer is bound to.
     *
     * The context array required by ImportsViaPreview is not used, because
     * the purchase order is bound through forPurchaseOrder().
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $context
     */
    protected function persistRow(array $data, int $actorId, array $context = []): void
    {
        if ($this->purchaseOrder === null) {
            throw new InvalidArgumentException('A purchase order is required to import purchase order items.');
        }

        $this->createItem($this->purchaseOrder, $data, $actorId);
    }

    /**
     * Import purchase order items from an uploaded CSV file.
     *
     * @return array{imported: int, skipped: array<int, array{row: int, reason: string}>}
     */
    public function import(
        UploadedFile $file,
        PurchaseOrder $purchaseOrder,
        int $actorId
    ): array {
        $handle = fopen($file->getRealPath(), 'r');

        $header = fgetcsv($handle);
        $header = array_map(fn (string $column) => strtolower(trim($column)), $header ?: []);

        $missing = array_diff(self::REQUIRED_COLUMNS, $header);

        if (! empty($missing)) {
            fclose($handle);

            return [
                'imported' => 0,
                'skipped' => [[
                    'row' => 0,
                    'reason' => 'Missing required column(s): '.implode(', ', $missing),
                ]],
            ];
        }

        $imported = 0;
        $skipped = [];
        $rowNumber = 1;
        $actor = User::findOrFail($actorId);

        DB::transaction(function () use ($handle, $header, $purchaseOrder, $actor, $actorId, &$imported, &$skipped, &$rowNumber) {
            while (($row = fgetcsv($handle)) !== false) {
                $rowNumber++;

                if (count($row) !== count($header)) {
                    $skipped[] = [
                        'row' => $rowNumber,
                        'reason' => sprintf(
                            'Expected %d columns but found %d',
                            count($header),
                            count($row),
                        ),
                    ];

                    continue;
                }

                $data = array_combine($header, $row);

                $error = $this->validateRow($data);

                if ($error !== null) {
                    $skipped[] = ['row' => $rowNumber, 'reason' => $error];

                    continue;
                }

                $purchaseOrderItem = $this->createItem($purchaseOrder, $data, $actorId);

                $this->auditLogService->record(
                    Log::ACTION_IMPORT_PURCHASE_ORDER_ITEM,
                    $actor,
                    $purchaseOrderItem,
                    ['after' => $this->auditLogService->snapshot($purchaseOrderItem)],
                );

                $imported++;
            }
        });

        fclose($handle);

        return ['imported' => $imported, 'skipped' => $skipped];
    }

    /**
     * Validate a single row, returning an error string or null if valid.
     *
     * @param  array<string, mixed>  $data
     */
    protected function validateRow(array $data, ?int $actorId = null): ?string
    {
        foreach (self::REQUIRED_COLUMNS as $column) {
            if (trim((string) ($data[$column] ?? '')) === '') {
                return "Missing value for '{$column}'";
            }
        }

        $lengths = ['name' => 255, 'description' => 2000, 'unit' => 32];

        foreach ($lengths as $column => $max) {
            if (mb_strlen(trim((string) ($data[$column] ?? ''))) > $max) {
                return "{$column} must be {$max} characters or fewer";
            }
        }

        foreach (['quantity', 'unit_price', 'tax_rate'] as $column) {
            $value = trim((string) ($data[$column] ?? ''));

            if ($value === '') {
                continue;
            }

            if (! is_numeric($value) || (float) $value < 0) {
                return "{$column} must be a number that is not negative";
            }

            if ((float) $value > self::MAX_DECIMAL) {
                return "{$column} is too large";
            }
        }

        if ((float) $data['quantity'] <= 0) {
            return 'quantity must be greater than zero';
        }

        $taxRate = trim((string) ($data['tax_rate'] ?? ''));

        if ($taxRate !== '' && (float) $taxRate > 100) {
            return 'tax_rate must be between 0 and 100';
        }

        $position = trim((string) ($data['position'] ?? ''));

        if ($position !== '' && (filter_var($position, FILTER_VALIDATE_INT) === false || (int) $position < 0)) {
            return 'position must be a whole number that is not negative';
        }

        $productId = trim((string) ($data['product_id'] ?? ''));

        if ($productId !== '') {
            if (filter_var($productId, FILTER_VALIDATE_INT) === false) {
                return 'product_id must be a whole number';
            }

            if (! Product::query()->whereKey((int) $productId)->exists()) {
                return "product_id {$productId} does not exist";
            }
        }

        return null;
    }

    /**
     * Build and save a line from a CSV row. Empty strings become null.
     *
     * @param  array<string, mixed>  $data
     */
    private function createItem(PurchaseOrder $purchaseOrder, array $data, int $actorId): PurchaseOrderItem
    {
        $clean = [];

        foreach (array_merge(self::REQUIRED_COLUMNS, self::OPTIONAL_COLUMNS) as $column) {
            $value = isset($data[$column]) ? trim((string) $data[$column]) : null;
            $clean[$column] = $value === '' ? null : $value;
        }

        $prepared = $this->dataPreparation->prepareForCreation($clean, $purchaseOrder, $actorId);

        $purchaseOrderItem = new PurchaseOrderItem($prepared['attributes']);
        $purchaseOrderItem->forceFill($prepared['system'])->save();

        return $purchaseOrderItem;
    }
}
