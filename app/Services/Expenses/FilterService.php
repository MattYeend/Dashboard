<?php

declare(strict_types=1);

namespace App\Services\Expenses;

use App\Models\Expense;
use App\Services\EscapesLikeValues;
use Illuminate\Database\Eloquent\Builder;

class FilterService
{
    use EscapesLikeValues;

    /**
     * Free-text search over the searchable columns only.
     *
     * @param  Builder<Expense>  $query
     * @return Builder<Expense>
     */
    public function applySearch(
        Builder $query,
        ?string $search
    ): Builder {
        if ($search === null || trim($search) === '') {
            return $query;
        }

        $term = '%'.$this->escapeLikeValue(trim($search)).'%';

        return $query->where(function (Builder $q) use ($term): void {
            $q->where('reference', 'like', $term)
                ->orWhere('description', 'like', $term);
        });
    }

    /**
     * Filter by category, ignoring anything outside the allow-list.
     *
     * @param  Builder<Expense>  $query
     * @return Builder<Expense>
     */
    public function applyCategory(
        Builder $query,
        mixed $value
    ): Builder {
        if (! is_string($value) || ! array_key_exists($value, config('expenses.categories'))) {
            return $query;
        }

        return $query->where('category', $value);
    }

    /**
     * Filter by an integer foreign key.
     *
     * @param  Builder<Expense>  $query
     * @return Builder<Expense>
     */
    public function applyForeignKey(
        Builder $query,
        string $column,
        mixed $value
    ): Builder {
        if (! is_scalar($value) || ! ctype_digit((string) $value)) {
            return $query;
        }

        return $query->where($column, (int) $value);
    }

    /**
     * Apply all filters to the query.
     *
     * @param  Builder<Expense>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Expense>
     */
    public function applyAll(
        Builder $query,
        array $filters
    ): Builder {
        $search = $filters['search'] ?? null;

        $query = $this->applySearch($query, is_string($search) ? $search : null);
        $query = $this->applyCategory($query, $filters['category'] ?? null);

        foreach (['status_id', 'supplier_id', 'purchase_order_id'] as $column) {
            $query = $this->applyForeignKey($query, $column, $filters[$column] ?? null);
        }

        return $query;
    }
}
