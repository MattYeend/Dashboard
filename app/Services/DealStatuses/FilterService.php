<?php

declare(strict_types=1);

namespace App\Services\DealStatuses;

use App\Models\DealStatus;
use App\Services\EscapesLikeValues;
use Illuminate\Database\Eloquent\Builder;

class FilterService
{
    use EscapesLikeValues;

    /**
     * Apply a search filter to the query.
     *
     * @param  Builder<DealStatus>  $query
     * @return Builder<DealStatus>
     */
    public function applySearch(
        Builder $query, 
        ?string $search
        ): Builder
    {
        if ($search === null) {
            return $query;
        }

        $search = $this->escapeLikeValue($search);

        return $query->where(function (Builder $q) use ($search): void {
            $q->where('title', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%");
        });
    }

    /**
     * Apply all filters to the query.
     *
     * @param  Builder<DealStatus>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<DealStatus>
     */
    public function applyAll(
        Builder $query, 
        array $filters
        ): Builder
    {
        return $this->applySearch($query, $filters['search'] ?? null);
    }
}
