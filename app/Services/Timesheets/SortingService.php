<?php

declare(strict_types=1);

namespace App\Services\Timesheets;

use App\Models\Timesheet;
use App\Models\TimesheetStatus;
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
        'week_start' => 'Week Starting',
        'total_minutes' => 'Total Time',
        'status_id' => 'Status',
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
     * Put other users' submitted timesheets first. Call before applySorting()
     * so that it becomes the primary ordering.
     *
     * @param  Builder<Timesheet>  $query
     * @return Builder<Timesheet>
     */
    public function applyApprovalQueue(Builder $query, int $approverId): Builder
    {
        $submittedId = TimesheetStatus::query()
            ->where('system_key', TimesheetStatus::KEY_SUBMITTED)
            ->value('id');

        if ($submittedId === null) {
            return $query;
        }

        return $query->orderByRaw(
            'CASE WHEN status_id = ? AND user_id <> ? THEN 0 ELSE 1 END',
            [$submittedId, $approverId]
        );
    }

    /**
     * Apply sorting to the query.
     *
     * @param  Builder<Timesheet>  $query
     * @return Builder<Timesheet>
     */
    public function applySorting(
        Builder $query,
        ?string $sortBy = 'created_at',
        ?string $sortDirection = 'desc'
    ): Builder {
        $column = array_key_exists((string) $sortBy, self::SORT_FIELDS) ? (string) $sortBy : 'created_at';
        $direction = strtolower($sortDirection ?? 'desc') === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($column, $direction)->orderBy('id', 'desc');
    }
}
