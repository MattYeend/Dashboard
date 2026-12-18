<?php

declare(strict_types=1);

namespace App\Services\TimeEntries;

use App\Models\TimeEntry;
use Illuminate\Database\Eloquent\Builder;

class SortingService
{
    /**
     * Allow-list of sortable columns. Anything else falls back to created_at,
     * so a request can never inject a column name into ORDER BY.
     *
     * @var array<string, string>
     */
    private const SORT_FIELDS = [
        'entry_date' => 'Date',
        'duration_minutes' => 'Minutes',
        'is_billable' => 'Billable',
        'created_at' => 'Created Date',
    ];

    /**
     * Get available sort fields.
     *
     * @return array<string, string>
     */
    public function getAvailableSortFields(): array
    {
        return self::SORT_FIELDS;
    }

    /**
     * Apply sorting to the query.
     *
     * @param  Builder<TimeEntry>  $query
     * @return Builder<TimeEntry>
     */
    public function applySorting(
        Builder $query,
        mixed $sortBy = 'created_at',
        mixed $sortDirection = 'desc'
    ): Builder {
        $column = is_string($sortBy) && array_key_exists($sortBy, self::SORT_FIELDS)
            ? $sortBy
            : 'created_at';
        $direction = is_string($sortDirection) && strtolower($sortDirection) === 'asc'
            ? 'asc'
            : 'desc';

        return $query->orderBy($column, $direction)->orderBy('id', 'desc');
    }
}
