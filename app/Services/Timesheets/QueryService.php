<?php

declare(strict_types=1);

namespace App\Services\Timesheets;

use App\Models\Timesheet;
use App\Models\TimesheetStatus;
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
        'approver',
        'status',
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
    ) {}

    /**
     * Get paginated timesheets with filters.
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
     * Get a single timesheet by model.
     *
     * @return array<string, mixed>
     */
    public function getById(User $user, Timesheet $timesheet): array
    {
        $timesheet->loadMissing(self::RELATIONS);

        return array_merge(
            ['timesheet' => $this->formatterService->format($timesheet)],
            [
                'canEdit' => $user->can('update', $timesheet),
                'canDelete' => $user->can('delete', $timesheet),
            ],
            $this->getPermissions($user),
            $this->baseData(),
        );
    }

    /**
     * Get data needed to populate create and edit forms.
     *
     * @return array<string, mixed>
     */
    public function getFormData(): array
    {
        return [
            // No select options for this model.
        ];
    }

    /**
     * Build the base query with visibility and filters.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Timesheet>
     */
    protected function buildQuery(User $user, array $filters): Builder
    {
        $query = Timesheet::query()->with(self::RELATIONS);

        $query = $this->filterService->applyAll($query, $filters, $user);

        return $this->applySorting($query, $filters);
    }

    /**
     * Paginate the query and return as a plain array.
     *
     * @param  Builder<Timesheet>  $query
     * @return array<string, mixed>
     */
    protected function paginate(
        Builder $query,
        int $perPage
    ): array {
        $paginator = $query->paginate($perPage)->withQueryString();

        return [
            'timesheets' => [
                'data' => array_map(
                    fn (Timesheet $timesheet) => $this->formatterService->format($timesheet),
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
                'can_create' => $user->can('create', Timesheet::class),
                'can_view_any' => $user->can('viewAny', Timesheet::class),
                'can_view_all' => $user->can('view any timesheet'),
                'can_import' => $user->can('import', Timesheet::class),
                'can_export' => $user->can('export', Timesheet::class),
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
            'statuses' => TimesheetStatus::query()
                ->orderBy('title')
                ->get(['id', 'title', 'system_key', 'background_colour', 'text_colour']),
        ];
    }

    /**
     * Apply trash filtering and sorting to the query.
     *
     * @param  Builder<Timesheet>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Timesheet>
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
            $filters['sort_by'] ?? 'week_start',
            $filters['sort_direction'] ?? 'desc'
        );
    }
}
