<?php

declare(strict_types=1);

namespace App\Services\TimesheetStatuses;

use App\Models\TimesheetStatus;
use App\Services\EscapesLikeValues;
use Illuminate\Database\Eloquent\Builder;

class FilterService
{
    use EscapesLikeValues;

    /**
     * Apply a free-text search over the searchable columns only.
     *
     * @param  Builder<TimesheetStatus>  $query
     * @return Builder<TimesheetStatus>
     */
    public function applySearch(Builder $query, ?string $search): Builder
    {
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
     * Apply all filters to the query.
     *
     * @param  Builder<TimesheetStatus>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<TimesheetStatus>
     */
    public function applyAll(Builder $query, array $filters): Builder
    {
        return $this->applySearch($query, $filters['search'] ?? null);
    }
}
