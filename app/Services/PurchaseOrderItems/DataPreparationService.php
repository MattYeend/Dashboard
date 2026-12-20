<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrderItems;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use Illuminate\Validation\ValidationException;

class DataPreparationService
{
    /**
     * Whitelist of attributes a request may change. System managed fields
     * (purchase order, received quantity, totals, audit columns) are never
     * accepted here.
     *
     * @var array<int, string>
     */
    private const UPDATABLE = [
        'product_id',
        'position',
        'name',
        'description',
        'unit',
        'quantity',
        'unit_price',
        'tax_rate',
        'meta',
    ];

    /**
     * Prepare purchase order item data for creation.
     *
     * @param  array<string, mixed>  $data
     * @return array{attributes: array<string, mixed>, system: array<string, mixed>}
     *
     * @throws ValidationException
     */
    public function prepareForCreation(array $data, PurchaseOrder $purchaseOrder, int $createdBy): array
    {
        $attributes = $this->snapshotFromProduct([
            'product_id' => isset($data['product_id']) ? (int) $data['product_id'] : null,
            'position' => isset($data['position']) ? (int) $data['position'] : $this->nextPosition($purchaseOrder),
            'name' => trim((string) ($data['name'] ?? '')),
            'description' => $data['description'] ?? null,
            'unit' => isset($data['unit']) ? trim((string) $data['unit']) : null,
            'quantity' => $data['quantity'] ?? 1,
            'unit_price' => $data['unit_price'] ?? 0,
            'tax_rate' => $data['tax_rate'] ?? 20,
            'meta' => $data['meta'] ?? null,
        ]);

        $totals = $this->calculateTotals($attributes['quantity'], $attributes['unit_price'], $attributes['tax_rate']);

        return [
            'attributes' => $attributes + ['created_by' => $createdBy],
            'system' => [
                'purchase_order_id' => $purchaseOrder->id,
                'quantity_received' => 0,
                'line_total' => $totals['line_total'],
                'line_tax' => $totals['line_tax'],
            ],
        ];
    }

    /**
     * Prepare purchase order item data for update.
     *
     * Only whitelisted keys that are present in the request are returned,
     * so omitted fields are never cleared.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepareForUpdate(array $data): array
    {
        $payload = [];

        foreach (self::UPDATABLE as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $payload[$field] = match ($field) {
                'product_id' => $data['product_id'] === null ? null : (int) $data['product_id'],
                'position' => $data['position'] === null ? null : (int) $data['position'],
                'name' => trim((string) $data['name']),
                'unit' => $data['unit'] === null ? null : trim((string) $data['unit']),
                'tax_rate' => $data['tax_rate'] ?? 20,
                default => $data[$field],
            };
        }

        return $payload;
    }

    /**
     * Copy the product name and cost price onto the line when a product is set.
     *
     * The line keeps these values, so a later product change never alters an
     * existing order. When the product has no cost price, the unit price
     * supplied with the line is kept.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function snapshotFromProduct(array $attributes): array
    {
        if (empty($attributes['product_id'])) {
            return $attributes;
        }

        $product = Product::query()
            ->whereKey((int) $attributes['product_id'])
            ->first();

        if ($product === null) {
            throw ValidationException::withMessages([
                'product_id' => 'The selected product could not be found.',
            ]);
        }

        $attributes['name'] = (string) $product->name;
        if ($product->cost_price !== null) {
            $attributes['unit_price'] = $product->cost_price;
        }

        return $attributes;
    }

    /**
     * Calculate the line total (net) and line tax, to 2 decimal places.
     *
     * @return array{line_total: string, line_tax: string}
     */
    public function calculateTotals(mixed $quantity, mixed $unitPrice, mixed $taxRate): array
    {
        $lineTotal = round((float) $quantity * (float) $unitPrice, 2);
        $lineTax = round($lineTotal * (float) $taxRate / 100, 2);

        return [
            'line_total' => number_format($lineTotal, 2, '.', ''),
            'line_tax' => number_format($lineTax, 2, '.', ''),
        ];
    }

    /**
     * The next free position on the purchase order, soft-deleted lines included.
     */
    public function nextPosition(PurchaseOrder $purchaseOrder): int
    {
        return (int) PurchaseOrderItem::withTrashed()
            ->where('purchase_order_id', $purchaseOrder->id)
            ->max('position') + 1;
    }
}
