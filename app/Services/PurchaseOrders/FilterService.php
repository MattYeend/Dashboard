<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Models\PurchaseOrder;
use App\Services\EscapesLikeValues;
use Illuminate\Database\Eloquent\Builder;

class FilterService
{
    use EscapesLikeValues;

    /**
     * Apply the free-text search filter.
     *
     * @param  Builder<PurchaseOrder>  $query
     * @return Builder<PurchaseOrder>
     */
    public function applySearch(Builder $query, ?string $search): Builder
    {
        if ($search === null || trim($search) === '') {
            return $query;
        }

        $search = $this->escapeLikeValue(trim($search));

        // Grouped, so the OR conditions cannot escape the tenant scope.
        return $query->where(function (Builder $q) use ($search): void {
            $q->where('po_number', 'like', "%{$search}%")
                ->orWhere('title', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")
                ->orWhere('notes', 'like', "%{$search}%");
        });
    }

    /**
     * Apply the status filter. Anything that is not a whole number is ignored.
     *
     * @param  Builder<PurchaseOrder>  $query
     * @return Builder<PurchaseOrder>
     */
    public function applyStatus(Builder $query, int|string|null $statusId): Builder
    {
        if ($statusId === null || $statusId === '' || ! ctype_digit((string) $statusId)) {
            return $query;
        }

        return $query->where('status_id', (int) $statusId);
    }

    /**
     * Apply all filters to the query.
     *
     * @param  Builder<PurchaseOrder>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<PurchaseOrder>
     */
    public function applyAll(Builder $query, array $filters): Builder
    {
        $query = $this->applySearch($query, $filters['search'] ?? null);

        return $this->applyStatus($query, $filters['status_id'] ?? null);
    }
}
