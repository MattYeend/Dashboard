<?php

declare(strict_types=1);

namespace App\Services\Pipelines;

use App\Models\Pipeline;
use App\Models\PipelineStatus;
use App\Models\User;
use App\Services\TrashFilterService;
use Illuminate\Database\Eloquent\Builder;

class QueryService
{
    /**
     * Inject the required services into the query service.
     */
    public function __construct(
        protected readonly SortingService $sortingService,
        protected readonly TrashFilterService $trashFilterService,
        protected readonly FilterService $filterService,
        protected readonly FormatterService $formatterService
    ) {}

    /**
     * Get paginated pipeline with filters.
     */
    public function getPaginated(
        User $actor,
        array $filters = []
    ): array {
        $query = $this->buildQuery($filters);
        $paginated = $this->paginate(
            $query,
            max(1, min((int) ($filters['per_page'] ?? 15), 100))
        );

        return array_merge(
            $paginated,
            $this->getPermissions($actor),
            $this->baseData(),
        );
    }

    /**
     * Get a single pipeline by ID.
     */
    public function getById(
        User $user, 
        Pipeline $pipeline
        ): array
    {
        $pipeline->loadMissing([
            'status',
            'stages',
            'assignee',
            'creator',
            'updater',
            'deleter',
            'restorer',
        ]);

        return array_merge(
            [
                'pipeline' => $this->formatterService->format($pipeline),
                'canEdit' => $user->can('update', $pipeline),
            ],
            $this->getPermissions($user),
            $this->baseData(),
        );
    }

    /**
     * Get the data required to render the create-pipeline form, including
     * the assignable users list and permissions for the current user.
     */
    public function getCreateData(User $user): array
    {
        return array_merge(
            $this->getPermissions($user),
            $this->baseData(),
        );
    }

    /**
     * Build the base query with filters.
     */
    protected function buildQuery(array $filters): Builder
    {
        $query = Pipeline::query()->with(
            'status',
            'assignee',
            'creator',
            'updater',
            'deleter',
            'restorer'
        )->withCount('stages');

        $query = $this->filterService->applyAll($query, $filters);

        return $this->applySorting($query, $filters);
    }

    /**
     * Paginate the query and return as plain array.
     *
     * @param  Builder<Pipeline>  $query
     */
    protected function paginate(
        Builder $query,
        int $perPage
    ): array {
        $paginator = $query->paginate($perPage)->withQueryString();

        return [
            'pipelines' => [
                'data' => array_map(
                    fn (Pipeline $pipeline) => $this->formatterService->format($pipeline),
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
     */
    protected function getPermissions(User $user): array
    {
        return [
            'permissions_meta' => [
                'can_create' => $user->can('create', Pipeline::class),
                'can_view_any' => $user->can('viewAny', Pipeline::class),
                'can_export' => $user->can('export', Pipeline::class),
            ],
        ];
    }

    /**
     * Get base data for the view.
     */
    protected function baseData(): array
    {
        return [
            'sort_fields' => $this->sortingService->getAvailableSortFields(),
            'trash_filters' => $this->trashFilterService->getFilterOptions(),
            'users' => User::query()
                ->select('id', 'name')
                ->orderBy('name')
                ->get(),
            'statuses' => PipelineStatus::query()
                ->select(
                    'id',
                    'title',
                    'background_colour',
                    'system_key',
                    'text_colour'
                )
                ->orderBy('title')
                ->get(),
        ];
    }

    /**
     * Apply sorting to the query.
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
            $filters['sort_by'] ?? 'title',
            $filters['sort_direction'] ?? 'asc'
        );
    }
}
