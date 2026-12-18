<?php

declare(strict_types=1);

namespace App\Services\TimeEntries;

use App\Models\TimeEntry;
use App\Models\User;
use App\Services\EscapesLikeValues;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;

class FilterService
{
    use EscapesLikeValues;

    /**
     * Inject the required services into the filter service.
     */
    public function __construct(
        protected readonly TimeableTypeRegistryService $timeableRegistry,
    ) {}

    /**
     * Limit the query to the time entries the user is allowed to see.
     *
     * @param  Builder<TimeEntry>  $query
     * @return Builder<TimeEntry>
     */
    public function applyVisibility(Builder $query, User $user): Builder
    {
        if ($user->can('view any time entry')) {
            return $query;
        }

        return $query->where('user_id', $user->id);
    }

    /**
     * Apply a free-text search over the description and the owner's name.
     *
     * @param  Builder<TimeEntry>  $query
     * @return Builder<TimeEntry>
     */
    public function applySearch(Builder $query, mixed $search): Builder
    {
        if (! is_string($search) || trim($search) === '') {
            return $query;
        }

        $search = $this->escapeLikeValue(trim($search));

        return $query->where(function (Builder $q) use ($search): void {
            $q->where('description', 'like', "%{$search}%")
                ->orWhereHas('user', function (Builder $user) use ($search): void {
                    $user->where('name', 'like', "%{$search}%");
                });
        });
    }

    /**
     * Apply owner filter to the query.
     *
     * @param  Builder<TimeEntry>  $query
     * @return Builder<TimeEntry>
     */
    public function applyUserFilter(Builder $query, ?int $userId): Builder
    {
        return $userId === null ? $query : $query->where('user_id', $userId);
    }

    /**
     * Apply timesheet filter to the query.
     *
     * @param  Builder<TimeEntry>  $query
     * @return Builder<TimeEntry>
     */
    public function applyTimesheetFilter(Builder $query, ?int $timesheetId): Builder
    {
        return $timesheetId === null ? $query : $query->where('timesheet_id', $timesheetId);
    }

    /**
     * Apply a work item filter. The type is a short key, never a class name.
     *
     * @param  Builder<TimeEntry>  $query
     * @return Builder<TimeEntry>
     */
    public function applyTimeableFilter(Builder $query, mixed $type, ?int $timeableId): Builder
    {
        if (! is_string($type) || $type === '') {
            return $query;
        }

        $morphClass = $this->timeableRegistry->morphClassFor(strtolower($type));

        if ($morphClass === null) {
            return $query->whereRaw('1 = 0');
        }

        $query->where('timeable_type', $morphClass);

        return $timeableId === null ? $query : $query->where('timeable_id', $timeableId);
    }

    /**
     * Apply billable filter to the query.
     *
     * @param  Builder<TimeEntry>  $query
     * @return Builder<TimeEntry>
     */
    public function applyBillableFilter(Builder $query, mixed $billable): Builder
    {
        if ($billable === null || $billable === '' || is_array($billable)) {
            return $query;
        }

        $value = filter_var($billable, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $value === null ? $query : $query->where('is_billable', $value);
    }

    /**
     * Apply an entry date range filter to the query.
     *
     * @param  Builder<TimeEntry>  $query
     * @return Builder<TimeEntry>
     */
    public function applyDateRangeFilter(Builder $query, ?string $from, ?string $to): Builder
    {
        if ($from !== null) {
            $query->where('entry_date', '>=', $from);
        }

        if ($to !== null) {
            $query->where('entry_date', '<=', $to);
        }

        return $query;
    }

    /**
     * Apply all filters to the query, including visibility for the user.
     *
     * @param  Builder<TimeEntry>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<TimeEntry>
     */
    public function applyAll(Builder $query, array $filters, User $user): Builder
    {
        $query = $this->applyVisibility($query, $user);
        $query = $this->applySearch($query, $filters['search'] ?? null);
        $query = $this->applyUserFilter($query, $this->intOrNull($filters['user_id'] ?? null));
        $query = $this->applyTimesheetFilter($query, $this->intOrNull($filters['timesheet_id'] ?? null));
        $query = $this->applyTimeableFilter(
            $query,
            $filters['timeable_type'] ?? null,
            $this->intOrNull($filters['timeable_id'] ?? null),
        );
        $query = $this->applyBillableFilter($query, $filters['is_billable'] ?? null);

        return $this->applyDateRangeFilter(
            $query,
            $this->dateOrNull($filters['date_from'] ?? null),
            $this->dateOrNull($filters['date_to'] ?? null),
        );
    }

    /**
     * Cast a filter value to a nullable integer.
     */
    private function intOrNull(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        return is_string($value) && ctype_digit($value) ? (int) $value : null;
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
