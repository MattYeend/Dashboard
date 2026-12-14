<?php

declare(strict_types=1);

namespace App\Services\Suppliers;

use App\Models\Supplier;
use App\Services\EscapesLikeValues;
use Illuminate\Database\Eloquent\Builder;

class FilterService
{
    use EscapesLikeValues;

    /**
     * Apply the free-text search filter.
     *
     * @param  Builder<Supplier>  $query
     * @return Builder<Supplier>
     */
    public function applySearch(Builder $query, ?string $search): Builder
    {
        if ($search === null || trim($search) === '') {
            return $query;
        }

        $search = $this->escapeLikeValue(trim($search));

        // Grouped, so the OR conditions cannot escape the tenant scope.
        return $query->where(function (Builder $q) use ($search): void {
            $q->where('supplier_number', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('account_reference', 'like', "%{$search}%");
        });
    }
}
