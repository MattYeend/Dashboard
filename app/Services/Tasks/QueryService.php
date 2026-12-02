<?php

declare(strict_types=1);

namespace App\Services\Tasks;

use App\Models\Milestone;
use App\Models\Organisation;
use App\Models\Project;
use App\Models\Tag;
use App\Models\Task;
use App\Models\TaskStatus;
use App\Models\User;
use App\Services\TrashFilterService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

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
     * Get paginated tasks with filters.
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
            ['projectOptions' => $this->projectOptions()],
        );
    }

    /**
     * Get a single task by ID.
     */
    public function getById(User $user, Task $task): array
    {
        $task->loadMissing([
            'assignee',
            'status',
            'project:id,name,code',
            'milestone:id,title',
            'tags',
            'creator',
            'updater',
            'deleter',
            'restorer',
        ]);

        return array_merge(
            ['task' => $this->formatterService->format($task)],
            $this->getPermissions($user),
            $this->baseData(),
        );
    }

    /**
     * Get data needed to populate create and edit forms.
     *
     * Project and milestone options are tenant scoped through the models.
     * The milestone list is limited to the projects returned, so a milestone
     * can never be offered for a project the user cannot see.
     */
    public function getFormData(): array
    {
        $projects = $this->projectOptions();

        return [
            'statuses' => TaskStatus::orderBy('title')->get([
                'id',
                'title',
                'system_key',
                'background_colour',
                'text_colour',
            ]),
            'tags' => Tag::orderBy('name')->get([
                'id',
                'name',
            ]),
            'users' => (Organisation::current()?->activeUsers()
                ?? User::query()->whereRaw('1 = 0'))
                ->orderBy('users.name')
                ->get(['users.id', 'users.name']),
            'projectOptions' => $projects,
            'milestoneOptions' => $this->milestoneOptions(
                array_column($projects, 'id')
            ),
        ];
    }

    /**
     * Get tasks whose due date or assigned date falls within the given range.
     */
    public function forDateRange(string $start, string $end): Collection
    {
        return Task::query()
            ->where(function ($query) use ($start, $end) {
                $query->whereBetween('due_date', [$start, $end])
                    ->orWhereBetween('assigned_date', [$start, $end]);
            })
            ->with(['assignee', 'status'])
            ->get();
    }

    /**
     * Build the base query with filters.
     */
    protected function buildQuery(array $filters): Builder
    {
        $query = Task::query()->with([
            'assignee',
            'status',
            'project:id,name,code',
            'milestone:id,title',
            'tags',
            'creator',
            'updater',
            'deleter',
            'restorer',
        ]);

        $query = $this->filterService->applyAll($query, $filters);

        return $this->applySorting($query, $filters);
    }

    /**
     * Paginate the query and return as a plain array.
     *
     * @param  Builder<Task>  $query
     */
    protected function paginate(
        Builder $query,
        int $perPage
    ): array {
        $paginator = $query->paginate($perPage)->withQueryString();

        return [
            'tasks' => [
                'data' => array_map(
                    fn (Task $task) => $this->formatterService->format($task),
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
                'can_create' => $user->can('create', Task::class),
                'can_view_any' => $user->can('viewAny', Task::class),
                'can_export' => $user->can('export', Task::class),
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
        ];
    }

    /**
     * Get tenant scoped project options for selects and filters.
     *
     * @return array<int, array{id: int, label: string}>
     */
    protected function projectOptions(): array
    {
        return Project::query()
            ->orderBy('name')
            ->get(['id', 'name', 'code'])
            ->map(fn (Project $project): array => [
                'id' => $project->id,
                'label' => $project->code.' '.$project->name,
            ])
            ->values()
            ->all();
    }

    /**
     * Get milestone options limited to the given project ids.
     *
     * @param  array<int, int>  $projectIds
     * @return array<int, array{id: int, label: string, project_id: int}>
     */
    protected function milestoneOptions(array $projectIds): array
    {
        if ($projectIds === []) {
            return [];
        }

        return Milestone::query()
            ->whereIn('project_id', $projectIds)
            ->orderBy('due_date')
            ->get(['id', 'title', 'project_id'])
            ->map(fn (Milestone $milestone): array => [
                'id' => $milestone->id,
                'label' => $milestone->title,
                'project_id' => $milestone->project_id,
            ])
            ->values()
            ->all();
    }

    /**
     * Apply sorting and trash filtering to the query.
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
