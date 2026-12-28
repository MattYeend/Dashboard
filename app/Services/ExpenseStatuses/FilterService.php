<?php

declare(strict_types=1);

namespace App\Services\ExpenseStatuses;

use App\Models\ExpenseStatus;
use App\Services\EscapesLikeValues;
use Illuminate\Database\Eloquent\Builder;

class FilterService
{
    use EscapesLikeValues;

    /**
     * Apply search filter to query.
     *
     * @param  Builder<ExpenseStatus>  $query
     * @return Builder<ExpenseStatus>
     */
    public function applySearch(
        Builder $query,
        ?string $search
    ): Builder {
        if ($search === null || $search === '') {
            return $query;
        }

        $search = $this->escapeLikeValue($search);

        return $query->where(function (Builder $q) use ($search): void {
            $q->where('title', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%");
        });
    }

    /**
     * Apply all filters to query.
     *
     * @param  Builder<ExpenseStatus>  $query
     * @param  array<string,mixed>  $filters
     * @return Builder<ExpenseStatus>
     */
    public function applyAll(
        Builder $query,
        array $filters
    ): Builder {
        return $this->applySearch($query, $filters['search'] ?? null);
    }
}
