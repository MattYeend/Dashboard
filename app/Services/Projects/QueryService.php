<?php

declare(strict_types=1);

namespace App\Services\Projects;

use App\Models\Company;
use App\Models\Organisation;
use App\Models\Project;
use App\Models\ProjectStatus;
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
        'owner',
        'company',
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
     * Get paginated projects with filters.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getPaginated(
        User $user,
        array $filters = []
    ): array {
        $query = $this->buildQuery($filters);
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
     * Get a single project by model.
     *
     * @return array<string, mixed>
     */
    public function getById(
        User $user, 
        Project $project
        ): array
    {
        $project->loadMissing(self::RELATIONS);

        return array_merge(
            [
                'project' => $this->formatterService->format($project),
                'canEdit' => $user->can('update', $project),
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
        $organisation = Organisation::current();

        $owners = $organisation === null
            ? collect()
            : $organisation->activeUsers()
                ->orderBy('users.name')
                ->get(['users.id', 'users.name']);

        return [
            'companyOptions' => Company::query()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Company $company): array => ['value' => $company->id, 'label' => $company->name])
                ->all(),
            'ownerOptions' => $owners
                ->map(fn (User $user): array => ['value' => $user->id, 'label' => $user->name])
                ->all(),
        ];
    }

    /**
     * Build the base query with filters.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Project>
     */
    protected function buildQuery(array $filters): Builder
    {
        $query = Project::query()->with(self::RELATIONS);

        $query = $this->filterService->applyAll($query, $filters);

        return $this->applySorting($query, $filters);
    }

    /**
     * Paginate the query and return as a plain array.
     *
     * @param  Builder<Project>  $query
     * @return array<string, mixed>
     */
    protected function paginate(
        Builder $query,
        int $perPage
    ): array {
        $paginator = $query->paginate($perPage)->withQueryString();

        return [
            'projects' => [
                'data' => array_map(
                    fn (Project $project) => $this->formatterService->format($project),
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
                'can_create' => $user->can('create', Project::class),
                'can_view_any' => $user->can('viewAny', Project::class),
                'can_import' => $user->can('import', Project::class),
                'can_export' => $user->can('export', Project::class),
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
            'statuses' => ProjectStatus::query()
                ->orderBy('title')
                ->get(['id', 'title', 'system_key', 'background_colour', 'text_colour']),
        ];
    }

    /**
     * Apply trash filtering and sorting to the query.
     *
     * @param  Builder<Project>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Project>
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
            $filters['sort_by'] ?? 'created_at',
            $filters['sort_direction'] ?? 'desc'
        );
    }
}
