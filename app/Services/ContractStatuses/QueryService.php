<?php

declare(strict_types=1);

namespace App\Services\ContractStatuses;

use App\Models\ContractStatus;
use App\Models\User;
use App\Services\TrashFilterService;
use Illuminate\Database\Eloquent\Builder;

class QueryService
{
    /**
     * Relations eager loaded to avoid N+1 queries under strict mode.
     */
    private const RELATIONS = [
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
     * Get paginated contract statuses with filters.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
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
     * Get a single contract status by ID.
     *
     * @return array<string, mixed>
     */
    public function getById(
        User $user,
        ContractStatus $contractStatus
    ): array {
        $contractStatus->loadMissing(self::RELATIONS);

        return array_merge(
            [
                'contractStatus' => $this->formatterService->format($contractStatus),
                'canEdit' => $user->can('update', $contractStatus),
                'canDelete' => $user->can('delete', $contractStatus),
            ],
            $this->getFormData(),
            $this->getPermissions($user),
            $this->baseData(),
        );
    }

    /**
     * Get the data needed to render the Create/Edit contract status form.
     *
     * Contract statuses need no extra form data.
     *
     * @return array<string, mixed>
     */
    public function getFormData(): array
    {
        return [];
    }

    /**
     * Build the base query with filters.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<ContractStatus>
     */
    protected function buildQuery(array $filters): Builder
    {
        $query = ContractStatus::query()->with(self::RELATIONS);

        $query = $this->filterService->applyAll($query, $filters);

        return $this->applySorting($query, $filters);
    }

    /**
     * Paginate the query and return as plain array.
     *
     * @param  Builder<ContractStatus>  $query
     * @return array<string, mixed>
     */
    protected function paginate(
        Builder $query,
        int $perPage
    ): array {
        $paginator = $query->paginate($perPage)->withQueryString();

        return [
            'contractStatuses' => [
                'data' => array_map(
                    fn (ContractStatus $contractStatus) => $this->formatterService->format($contractStatus),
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
     * @return array<string, mixed>
     */
    protected function getPermissions(User $user): array
    {
        return [
            'permissions_meta' => [
                'can_create' => $user->can('create', ContractStatus::class),
                'can_view_any' => $user->can('viewAny', ContractStatus::class),
                'can_export' => $user->can('export', ContractStatus::class),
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
        ];
    }

    /**
     * Apply trash filtering and sorting to the query.
     *
     * @param  Builder<ContractStatus>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<ContractStatus>
     */
    private function applySorting(
        Builder $query,
        array $filters
    ): Builder {
        $query = $this->trashFilterService->applyFilter(
            $query,
            $this->stringFilter($filters, 'trashed')
        );

        return $this->sortingService->applySorting(
            $query,
            $this->stringFilter($filters, 'sort_by'),
            $this->stringFilter($filters, 'sort_direction')
        );
    }

    /**
     * Read a filter only when it is a string, so array query parameters
     * cannot cause a server error.
     *
     * @param  array<string, mixed>  $filters
     */
    private function stringFilter(
        array $filters,
        string $key
    ): ?string {
        $value = $filters[$key] ?? null;

        return is_string($value) ? $value : null;
    }
}
