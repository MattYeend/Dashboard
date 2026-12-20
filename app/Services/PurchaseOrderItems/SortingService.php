<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrderItems;

use App\Models\PurchaseOrderItem;
use Illuminate\Database\Eloquent\Builder;

class SortingService
{
    /**
     * Allow-list of sortable columns. Anything else falls back to position,
     * so a request can never inject a column name into ORDER BY.
     *
     * @var array<string, string>
     */
    private const SORT_FIELDS = [
        'position' => 'Position',
        'name' => 'Name',
        'quantity' => 'Quantity',
        'unit_price' => 'Unit Price',
        'line_total' => 'Line Total',
        'created_at' => 'Created Date',
    ];

    /**
     * Get available sort fields.
     *
     * @return array<string, string>
     */
    public function getAvailableSortFields(): array
    {
        return self::SORT_FIELDS;
    }

    /**
     * Apply sorting to the query.
     *
     * @param  Builder<PurchaseOrderItem>  $query
     * @return Builder<PurchaseOrderItem>
     */
    public function applySorting(
        Builder $query,
        ?string $sortBy = 'position',
        ?string $sortDirection = 'asc'
    ): Builder {
        $column = array_key_exists((string) $sortBy, self::SORT_FIELDS) ? (string) $sortBy : 'position';
        $direction = strtolower($sortDirection ?? 'asc') === 'desc' ? 'desc' : 'asc';

        return $query->orderBy($column, $direction)->orderBy('id', 'asc');
    }
}
