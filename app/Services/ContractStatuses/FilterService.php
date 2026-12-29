<?php

declare(strict_types=1);

namespace App\Services\ContractStatuses;

use App\Models\ContractStatus;
use App\Services\EscapesLikeValues;
use Illuminate\Database\Eloquent\Builder;

class FilterService
{
    use EscapesLikeValues;

    /**
     * Apply search filter to query.
     *
     * @param  Builder<ContractStatus>  $query
     * @return Builder<ContractStatus>
     */
    public function applySearch(
        Builder $query,
        ?string $search
    ): Builder {
        if ($search === null || trim($search) === '') {
            return $query;
        }

        $search = $this->escapeLikeValue(trim($search));

        return $query->where(function (Builder $q) use ($search): void {
            $q->where('title', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%");
        });
    }

    /**
     * Apply all filters to query.
     *
     * @param  Builder<ContractStatus>  $query
     * @param  array<string,mixed>  $filters
     * @return Builder<ContractStatus>
     */
    public function applyAll(
        Builder $query,
        array $filters
    ): Builder {
        $search = $filters['search'] ?? null;

        // Array query parameters (?search[]=x) are ignored, not passed on.
        return $this->applySearch($query, is_string($search) ? $search : null);
    }
}
