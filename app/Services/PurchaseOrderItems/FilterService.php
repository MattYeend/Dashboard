<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrderItems;

use App\Models\PurchaseOrderItem;
use App\Services\EscapesLikeValues;
use Illuminate\Database\Eloquent\Builder;

class FilterService
{
    use EscapesLikeValues;

    /**
     * Apply a free-text search over the name and description.
     *
     * @param  Builder<PurchaseOrderItem>  $query
     * @return Builder<PurchaseOrderItem>
     */
    public function applySearch(Builder $query, ?string $search): Builder
    {
        if ($search === null || trim($search) === '') {
            return $query;
        }

        $search = $this->escapeLikeValue(trim($search));

        return $query->where(function (Builder $q) use ($search): void {
            $q->where('name', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%");
        });
    }

    /**
     * Apply product filter to the query.
     *
     * @param  Builder<PurchaseOrderItem>  $query
     * @return Builder<PurchaseOrderItem>
     */
    public function applyProductFilter(Builder $query, ?int $productId): Builder
    {
        return $productId === null ? $query : $query->where('product_id', $productId);
    }

    /**
     * Apply all filters to the query.
     *
     * @param  Builder<PurchaseOrderItem>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<PurchaseOrderItem>
     */
    public function applyAll(Builder $query, array $filters): Builder
    {
        $query = $this->applySearch($query, $filters['search'] ?? null);

        return $this->applyProductFilter(
            $query,
            ($filters['product_id'] ?? '') === '' ? null : (int) $filters['product_id']
        );
    }
}
