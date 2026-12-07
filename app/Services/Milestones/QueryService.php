<?php

declare(strict_types=1);

namespace App\Services\Milestones;

use App\Models\Milestone;
use App\Models\Project;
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
    private const RELATIONS = ['project', 'creator', 'updater', 'deleter', 'restorer'];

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
     * Get paginated milestones of a project with filters.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getPaginated(
        User $user,
        Project $project,
        array $filters = []
    ): array {
        $query = $this->buildQuery($project, $filters);
        $paginated = $this->paginate(
            $query,
            max(1, min((int) ($filters['per_page'] ?? 15), 100))
        );

        return array_merge(
            $paginated,
            $this->getPermissions($user),
            $this->baseData($project),
        );
    }

    /**
     * Get a single milestone of a project.
     *
     * @return array<string, mixed>
     */
    public function getById(
        User $user, 
        Project $project, 
        Milestone $milestone
        ): array
    {
        $milestone->loadMissing(self::RELATIONS);

        return array_merge(
            [
                'milestone' => $this->formatterService->format($milestone),
                'canEdit' => $user->can('update', $milestone),
            ],
            $this->getPermissions($user),
            $this->baseData($project),
        );
    }

    /**
     * Get data needed to populate create and edit forms.
     *
     * @return array<string, mixed>
     */
    public function getFormData(Project $project): array
    {
        return [
            'project' => $this->projectSummary($project),
        ];
    }

    /**
     * Build the base query with filters.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Milestone>
     */
    protected function buildQuery(Project $project, array $filters): Builder
    {
        $query = Milestone::query()
            ->where('project_id', $project->id)
            ->with(self::RELATIONS);

        $query = $this->filterService->applyAll($query, $filters);

        return $this->applySorting($query, $filters);
    }

    /**
     * Paginate the query and return as a plain array.
     *
     * @param  Builder<Milestone>  $query
     * @return array<string, mixed>
     */
    protected function paginate(
        Builder $query,
        int $perPage
    ): array {
        $paginator = $query->paginate($perPage)->withQueryString();

        return [
            'milestones' => [
                'data' => array_map(
                    fn (Milestone $milestone) => $this->formatterService->format($milestone),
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
                'can_create' => $user->can('create', Milestone::class),
                'can_view_any' => $user->can('viewAny', Milestone::class),
                'can_import' => $user->can('import', Milestone::class),
                'can_export' => $user->can('export', Milestone::class),
            ],
        ];
    }

    /**
     * Get base data for the view.
     *
     * @return array<string, mixed>
     */
    protected function baseData(Project $project): array
    {
        return [
            'project' => $this->projectSummary($project),
            'sort_fields' => $this->sortingService->getAvailableSortFields(),
            'trash_filters' => $this->trashFilterService->getFilterOptions(),
            'state_options' => array_map(
                fn (string $state): array => ['value' => $state, 'label' => ucfirst($state)],
                Milestone::STATES
            ),
        ];
    }

    /**
     * A small summary of the parent project, including the date window
     * a milestone's due date must fall inside.
     *
     * @return array<string, mixed>
     */
    private function projectSummary(Project $project): array
    {
        return [
            'id' => $project->id,
            'code' => $project->code,
            'name' => $project->name,
            'start_date' => $project->start_date?->format('Y-m-d'),
            'due_date' => $project->due_date?->format('Y-m-d'),
        ];
    }

    /**
     * Apply trash filtering and sorting to the query.
     *
     * @param  Builder<Milestone>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Milestone>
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
            $filters['sort_by'] ?? 'due_date',
            $filters['sort_direction'] ?? 'asc'
        );
    }
}
