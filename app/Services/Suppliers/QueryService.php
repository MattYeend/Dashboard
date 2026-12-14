<?php

declare(strict_types=1);

namespace App\Services\Suppliers;

use App\Models\Organisation;
use App\Models\Supplier;
use App\Models\User;
use App\Services\TrashFilterService;
use Illuminate\Database\Eloquent\Builder;

class QueryService
{
    private const RELATIONS = [
        'accountManager',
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
     * Get paginated suppliers with filters.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getPaginated(User $actor, array $filters = []): array
    {
        $paginated = $this->paginate(
            $this->buildQuery($filters),
            max(1, min((int) ($filters['per_page'] ?? 15), 100))
        );

        return array_merge(
            $paginated,
            $this->getPermissions($actor),
            $this->baseData(),
        );
    }

    /**
     * Get a single supplier, with the abilities the page needs.
     *
     * @return array<string, mixed>
     */
    public function getById(User $user, Supplier $supplier): array
    {
        return array_merge(
            ['supplier' => $this->formatterService->format($supplier)],
            ['abilities' => [
                'update' => $user->can('update', $supplier),
                'delete' => $user->can('delete', $supplier),
            ]],
            $this->getPermissions($user),
        );
    }

    /**
     * Get the data needed to render the Create and Edit supplier form.
     *
     * Only active members of the current organisation can be offered.
     *
     * @return array<string, mixed>
     */
    public function getFormData(): array
    {
        $members = Organisation::current()?->activeUsers()
            ->orderBy('users.name')
            ->get(['users.id', 'users.name']) ?? collect();

        return [
            'accountManagerOptions' => $members
                ->map(fn (User $user): array => ['value' => $user->id, 'label' => $user->name])
                ->values()
                ->all(),
            'currencies' => config('currencies.allowed'),
            'defaultCurrency' => config('currencies.default'),
        ];
    }

    /**
     * Build the base query with filters and sorting.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Supplier>
     */
    protected function buildQuery(array $filters): Builder
    {
        $query = Supplier::query()->with(self::RELATIONS);

        $query = $this->filterService->applySearch($query, $filters['search'] ?? null);

        $query = $this->trashFilterService->applyFilter($query, $filters['trashed'] ?? null);

        return $this->sortingService->applySorting(
            $query,
            $filters['sort_by'] ?? 'created_at',
            $filters['sort_direction'] ?? 'desc'
        );
    }

    /**
     * Paginate the query and return as a plain array.
     *
     * @param  Builder<Supplier>  $query
     * @return array<string, mixed>
     */
    protected function paginate(Builder $query, int $perPage): array
    {
        $paginator = $query->paginate($perPage)->withQueryString();

        return [
            'suppliers' => [
                'data' => array_map(
                    fn (Supplier $supplier) => $this->formatterService->format($supplier),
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
     * Get the permissions for the authenticated user.
     *
     * @return array<string, mixed>
     */
    protected function getPermissions(User $user): array
    {
        return [
            'permissions_meta' => [
                'can_create' => $user->can('create', Supplier::class),
                'can_view_any' => $user->can('viewAny', Supplier::class),
                'can_import' => $user->can('import', Supplier::class),
                'can_export' => $user->can('export', Supplier::class),
            ],
        ];
    }

    /**
     * Get the base data for the index view.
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
}
