<?php

declare(strict_types=1);

namespace App\Services\Expenses;

use App\Models\Expense;
use Illuminate\Database\Eloquent\Builder;

class SortingService
{
    /**
     * Allow-list of sortable columns, so a request can never inject a column
     * name into ORDER BY.
     *
     * @var array<string, string>
     */
    private const SORT_FIELDS = [
        'reference' => 'Reference',
        'description' => 'Description',
        'category' => 'Category',
        'incurred_on' => 'Date Incurred',
        'total_amount' => 'Total',
        'status_id' => 'Status',
        'created_at' => 'Created Date',
        'updated_at' => 'Updated Date',
    ];

    /**
     * Apply sorting to the query.
     *
     * @param  Builder<Expense>  $query
     * @return Builder<Expense>
     */
    public function applySorting(
        Builder $query,
        ?string $sortBy = 'created_at',
        ?string $sortDirection = 'desc'
    ): Builder {
        $column = array_key_exists((string) $sortBy, self::SORT_FIELDS)
            ? (string) $sortBy
            : 'created_at';

        $direction = strtolower((string) $sortDirection) === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($column, $direction)->orderByDesc('id');
    }

    /**
     * Get the available sort fields.
     *
     * @return array<string, string>
     */
    public function getAvailableSortFields(): array
    {
        return self::SORT_FIELDS;
    }
}
