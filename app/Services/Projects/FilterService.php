<?php

declare(strict_types=1);

namespace App\Services\Projects;

use App\Models\Project;
use App\Services\EscapesLikeValues;
use Illuminate\Database\Eloquent\Builder;

class FilterService
{
    use EscapesLikeValues;

    /**
     * Apply a free-text search over the searchable columns only.
     *
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public function applySearch(Builder $query, ?string $search): Builder
    {
        if ($search === null || trim($search) === '') {
            return $query;
        }

        $search = $this->escapeLikeValue(trim($search));

        return $query->where(function (Builder $q) use ($search): void {
            $q->where('name', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%");
        });
    }

    /**
     * Apply status filter to the query.
     *
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public function applyStatusFilter(Builder $query, ?int $statusId): Builder
    {
        return $statusId === null ? $query : $query->where('status_id', $statusId);
    }

    /**
     * Apply owner filter to the query.
     *
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public function applyOwnerFilter(Builder $query, ?int $ownerId): Builder
    {
        return $ownerId === null ? $query : $query->where('owner_id', $ownerId);
    }

    /**
     * Apply company filter to the query.
     *
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public function applyCompanyFilter(Builder $query, ?int $companyId): Builder
    {
        return $companyId === null ? $query : $query->where('company_id', $companyId);
    }

    /**
     * Apply all filters to the query.
     *
     * @param  Builder<Project>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Project>
     */
    public function applyAll(Builder $query, array $filters): Builder
    {
        $query = $this->applySearch($query, $filters['search'] ?? null);
        $query = $this->applyStatusFilter($query, $this->intOrNull($filters['status_id'] ?? null));
        $query = $this->applyOwnerFilter($query, $this->intOrNull($filters['owner_id'] ?? null));

        return $this->applyCompanyFilter($query, $this->intOrNull($filters['company_id'] ?? null));
    }

    /**
     * Cast a filter value to a nullable integer.
     */
    private function intOrNull(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }
}
