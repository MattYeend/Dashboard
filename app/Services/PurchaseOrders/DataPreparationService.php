<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderStatus;
use Illuminate\Support\Carbon;

class DataPreparationService
{
    /**
     * Fields a request may change. System-managed columns (status, amounts,
     * workflow timestamps and audit columns) are never listed.
     *
     * @var array<int, string>
     */
    private const UPDATABLE = [
        'supplier_id',
        'title',
        'buyer_id',
        'description',
        'notes',
        'terms',
        'currency',
        'ordered_at',
        'expected_at',
        'meta',
    ];

    /**
     * Inject the required services into the data preparation service.
     */
    public function __construct(
        private readonly TotalsService $totals,
    ) {}

    /**
     * Prepare purchase order data for creation.
     *
     * The status is always Draft and the amounts always start at zero, because
     * they are calculated from the order lines. Any status_id or amount in
     * $data is ignored.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepareForCreation(array $data): array
    {
        $data['currency'] ??= config('currencies.default');

        $prepared = [];

        foreach (self::UPDATABLE as $field) {
            $prepared[$field] = $this->normalise($field, $data[$field] ?? null);
        }

        return [
            ...$prepared,
            ...$this->totals->applyDiscount(0, 0, 0),
            'status_id' => PurchaseOrderStatus::idForKey(PurchaseOrderStatus::KEY_DRAFT),
        ];
    }

    /**
     * Prepare purchase order data for update. Only the keys supplied are
     * returned, so a PATCH never blanks the fields it did not send.
     *
     * The subtotal and tax are derived from the lines, so only a change to the
     * header discount triggers a recalculation here.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepareForUpdate(array $data, PurchaseOrder $purchaseOrder): array
    {
        $payload = [];

        foreach (self::UPDATABLE as $field) {
            if (array_key_exists($field, $data)) {
                $payload[$field] = $this->normalise($field, $data[$field]);
            }
        }

        if (array_key_exists('discount_amount', $data)) {
            $payload += $this->totals->applyDiscount(
                $purchaseOrder->subtotal,
                $data['discount_amount'] ?? 0,
                $purchaseOrder->tax_amount,
            );
        }

        return $payload;
    }

    /**
     * Normalise a single validated value for storage.
     */
    private function normalise(string $field, mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($field) {
            'supplier_id', 'buyer_id' => (int) $value,
            'ordered_at', 'expected_at' => Carbon::parse((string) $value)->toDateString(),
            'currency' => strtoupper(trim((string) $value)),
            'meta' => $value,
            default => trim((string) $value),
        };
    }
}
