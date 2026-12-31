<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Models\Contract;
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
        'contract_number' => 'Contract Number',
        'title' => 'Title',
        'start_date' => 'Start Date',
        'end_date' => 'End Date',
        'renewal_date' => 'Renewal Date',
        'value' => 'Value',
        'status_id' => 'Status',
        'created_at' => 'Created Date',
        'updated_at' => 'Updated Date',
    ];

    /**
     * Apply sorting to the query.
     *
     * @param  Builder<Contract>  $query
     * @return Builder<Contract>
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
