<?php

declare(strict_types=1);

namespace App\Services\ContractStatuses;

use App\Models\ContractStatus;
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
        'title' => 'Title',
        'created_at' => 'Created Date',
        'updated_at' => 'Updated Date',
    ];

    /**
     * Apply sorting to the query.
     *
     * @param  Builder<ContractStatus>  $query
     * @return Builder<ContractStatus>
     */
    public function applySorting(
        Builder $query,
        ?string $sortBy = 'title',
        ?string $sortDirection = 'asc'
    ): Builder {
        $column = array_key_exists((string) $sortBy, self::SORT_FIELDS)
            ? (string) $sortBy
            : 'title';

        $direction = strtolower((string) $sortDirection) === 'desc' ? 'desc' : 'asc';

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
