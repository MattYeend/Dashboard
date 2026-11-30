<?php

declare(strict_types=1);

namespace App\Services\Milestones;

use App\Models\Milestone;
use App\Services\EscapesLikeValues;
use Illuminate\Database\Eloquent\Builder;

class FilterService
{
    use EscapesLikeValues;

    /**
     * Apply a free-text search over the searchable columns only.
     *
     * @param  Builder<Milestone>  $query
     * @return Builder<Milestone>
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
     * Apply a filter on the derived state. Unknown values are ignored.
     *
     * @param  Builder<Milestone>  $query
     * @return Builder<Milestone>
     */
    public function applyStateFilter(Builder $query, ?string $state): Builder
    {
        $today = now()->toDateString();

        return match ($state) {
            Milestone::STATE_COMPLETED => $query->whereNotNull('completed_at'),
            Milestone::STATE_OVERDUE => $query->whereNull('completed_at')->where('due_date', '<', $today),
            Milestone::STATE_UPCOMING => $query->whereNull('completed_at')->where('due_date', '>=', $today),
            default => $query,
        };
    }

    /**
     * Apply all filters to the query.
     *
     * @param  Builder<Milestone>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Milestone>
     */
    public function applyAll(Builder $query, array $filters): Builder
    {
        $query = $this->applySearch($query, $filters['search'] ?? null);

        return $this->applyStateFilter($query, $filters['state'] ?? null);
    }
}
