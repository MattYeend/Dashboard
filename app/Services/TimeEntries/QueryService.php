<?php

declare(strict_types=1);

namespace App\Services\TimeEntries;

use App\Models\TimeEntry;
use App\Models\User;
use App\Services\TrashFilterService;
use Illuminate\Database\Eloquent\Builder;

class QueryService
{
    /**
     * Relations eager loaded to prevent N+1 queries. The repo runs with
     * Model::shouldBeStrict().
     *
     * @var array<int, string>
     */
    private const RELATIONS = [
        'user',
        'timesheet',
        'timeable',
        'creator',
        'updater',
        'deleter',
        'restorer',
    ];

    /**
     * Inject the required services into the query service.
     */
    public function __construct(
        protected readonly SortingService $sortingService,
        protected readonly TrashFilterService $trashFilterService,
        protected readonly FilterService $filterService,
        protected readonly FormatterService $formatterService,
        protected readonly TimeableTypeRegistryService $timeableRegistry,
    ) {}

    /**
     * Get paginated time entries with filters.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getPaginated(
        User $user,
        array $filters = []
    ): array {
        $query = $this->buildQuery($user, $filters);
        $paginated = $this->paginate(
            $query,
            max(1, min((int) ($filters['per_page'] ?? 15), 100))
        );

        return array_merge(
            $paginated,
            $this->getPermissions($user),
            $this->baseData(),
        );
    }

    /**
     * Get a single time entry by model.
     *
     * @return array<string, mixed>
     */
    public function getById(User $user, TimeEntry $timeEntry): array
    {
        $timeEntry->loadMissing(self::RELATIONS);

        return array_merge(
            ['timeEntry' => $this->formatterService->format($timeEntry)],
            [
                'canEdit' => $user->can('update', $timeEntry),
                'canDelete' => $user->can('delete', $timeEntry),
            ],
            $this->getPermissions($user),
            $this->baseData(),
        );
    }

    /**
     * Get data needed to populate create and edit forms.
     *
     * The work item itself is chosen with an async search on the frontend,
     * so only the allowed types are listed here.
     *
     * @return array<string, mixed>
     */
    public function getFormData(): array
    {
        return [
            'timeable_types' => $this->timeableRegistry->options(),
        ];
    }

    /**
     * Build the base query with visibility and filters.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<TimeEntry>
     */
    protected function buildQuery(User $user, array $filters): Builder
    {
        $query = TimeEntry::query()->with(self::RELATIONS);

        $query = $this->filterService->applyAll($query, $filters, $user);

        return $this->applySorting($query, $filters);
    }

    /**
     * Paginate the query and return as a plain array.
     *
     * @param  Builder<TimeEntry>  $query
     * @return array<string, mixed>
     */
    protected function paginate(
        Builder $query,
        int $perPage
    ): array {
        $paginator = $query->paginate($perPage)->withQueryString();

        return [
            'timeEntries' => [
                'data' => array_map(
                    fn (TimeEntry $timeEntry) => $this->formatterService->format($timeEntry),
                    $paginator->items()
                ),
                'links' => $paginator->linkCollection()->toArray(),
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                ],
            ],
        ];
    }

    /**
     * Get user permissions for the authenticated user.
     *
     * @return array<string, array<string, bool>>
     */
    protected function getPermissions(User $user): array
    {
        return [
            'permissions_meta' => [
                'can_create' => $user->can('create', TimeEntry::class),
                'can_view_any' => $user->can('viewAny', TimeEntry::class),
                'can_view_all' => $user->can('view any time entry'),
                'can_import' => $user->can('import', TimeEntry::class),
                'can_export' => $user->can('export', TimeEntry::class),
            ],
        ];
    }

    /**
     * Get base data for the view.
     *
     * @return array<string, mixed>
     */
    protected function baseData(): array
    {
        return [
            'sort_fields' => $this->sortingService->getAvailableSortFields(),
            'trash_filters' => $this->trashFilterService->getFilterOptions(),
            'timeable_types' => $this->timeableRegistry->options(),
        ];
    }

    /**
     * Apply trash filtering and sorting to the query.
     *
     * @param  Builder<TimeEntry>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<TimeEntry>
     */
    private function applySorting(
        Builder $query,
        array $filters
    ): Builder {
        $query = $this->trashFilterService->applyFilter(
            $query,
            $filters['trashed'] ?? null
        );

        return $this->sortingService->applySorting(
            $query,
            $filters['sort_by'] ?? 'entry_date',
            $filters['sort_direction'] ?? 'desc'
        );
    }
}
