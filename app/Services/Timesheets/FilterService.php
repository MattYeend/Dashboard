<?php

declare(strict_types=1);

namespace App\Services\Timesheets;

use App\Models\Timesheet;
use App\Models\User;
use App\Services\EscapesLikeValues;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;

class FilterService
{
    use EscapesLikeValues;

    /**
     * Limit the query to the timesheets the user is allowed to see.
     *
     * @param  Builder<Timesheet>  $query
     * @return Builder<Timesheet>
     */
    public function applyVisibility(Builder $query, User $user): Builder
    {
        if ($user->can('view any timesheet') || $user->can('approve timesheet')) {
            return $query;
        }

        return $query->where('user_id', $user->id);
    }

    /**
     * Apply a free-text search over the owner's name and the rejection reason.
     *
     * @param  Builder<Timesheet>  $query
     * @return Builder<Timesheet>
     */
    public function applySearch(Builder $query, ?string $search): Builder
    {
        if ($search === null || trim($search) === '') {
            return $query;
        }

        $search = $this->escapeLikeValue(trim($search));

        return $query->where(function (Builder $q) use ($search): void {
            $q->where('rejection_reason', 'like', "%{$search}%")
                ->orWhereHas('user', function (Builder $user) use ($search): void {
                    $user->where('name', 'like', "%{$search}%");
                });
        });
    }

    /**
     * Apply status filter to the query.
     *
     * @param  Builder<Timesheet>  $query
     * @return Builder<Timesheet>
     */
    public function applyStatusFilter(Builder $query, ?int $statusId): Builder
    {
        return $statusId === null ? $query : $query->where('status_id', $statusId);
    }

    /**
     * Apply owner filter to the query.
     *
     * @param  Builder<Timesheet>  $query
     * @return Builder<Timesheet>
     */
    public function applyUserFilter(Builder $query, ?int $userId): Builder
    {
        return $userId === null ? $query : $query->where('user_id', $userId);
    }

    /**
     * Apply a week range filter to the query.
     *
     * @param  Builder<Timesheet>  $query
     * @return Builder<Timesheet>
     */
    public function applyWeekRangeFilter(Builder $query, ?string $from, ?string $to): Builder
    {
        if ($from !== null) {
            $query->where('week_start', '>=', $from);
        }

        if ($to !== null) {
            $query->where('week_start', '<=', $to);
        }

        return $query;
    }

    /**
     * Apply all filters to the query, including visibility for the user.
     *
     * @param  Builder<Timesheet>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Timesheet>
     */
    public function applyAll(Builder $query, array $filters, User $user): Builder
    {
        $query = $this->applyVisibility($query, $user);
        $query = $this->applySearch($query, $filters['search'] ?? null);
        $query = $this->applyStatusFilter($query, $this->intOrNull($filters['status_id'] ?? null));
        $query = $this->applyUserFilter($query, $this->intOrNull($filters['user_id'] ?? null));

        return $this->applyWeekRangeFilter(
            $query,
            $this->dateOrNull($filters['week_from'] ?? null),
            $this->dateOrNull($filters['week_to'] ?? null),
        );
    }

    /**
     * Cast a filter value to a nullable integer.
     */
    private function intOrNull(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    /**
     * Accept only a real Y-m-d date, otherwise ignore the filter.
     */
    private function dateOrNull(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
    }
}
