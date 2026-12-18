<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Models\Organisation;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderStatus;
use App\Models\Supplier;
use App\Models\User;
use App\Services\TrashFilterService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class QueryService
{
    private const RELATIONS = [
        'supplier',
        'buyer',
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
     * Get paginated purchase orders with filters.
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
            ['statuses' => $this->statuses()],
        );
    }

    /**
     * Get a single purchase order, with the abilities the page needs.
     *
     * @return array<string, mixed>
     */
    public function getById(User $user, PurchaseOrder $purchaseOrder): array
    {
        return array_merge(
            ['purchaseOrder' => $this->formatterService->format($purchaseOrder)],
            ['abilities' => [
                'update' => $user->can('update', $purchaseOrder),
                'delete' => $user->can('delete', $purchaseOrder),
            ]],
            $this->getPermissions($user),
        );
    }

    /**
     * Get the data needed to render the Create and Edit purchase order form.
     *
     * Suppliers and buyers come from the current organisation only, so an
     * option from another tenant can never be offered. Only active suppliers
     * and active members are listed.
     *
     * @return array<string, mixed>
     */
    public function getFormData(): array
    {
        $suppliers = Supplier::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $members = Organisation::current()?->activeUsers()
            ->orderBy('users.name')
            ->get(['users.id', 'users.name']) ?? new Collection;

        return [
            'supplierOptions' => $suppliers
                ->map(fn (Supplier $supplier): array => ['value' => $supplier->id, 'label' => $supplier->name])
                ->values()
                ->all(),
            'buyerOptions' => $members
                ->map(fn (User $user): array => ['value' => $user->id, 'label' => $user->name])
                ->values()
                ->all(),
            'currencies' => config('currencies.allowed'),
            'defaultCurrency' => config('currencies.default'),
        ];
    }

    /**
     * Statuses for the index filter.
     *
     * @return Collection<int, PurchaseOrderStatus>
     */
    protected function statuses(): Collection
    {
        return PurchaseOrderStatus::query()
            ->orderBy('title')
            ->get(['id', 'title', 'background_colour', 'text_colour']);
    }

    /**
     * Build the base query with filters and sorting.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<PurchaseOrder>
     */
    protected function buildQuery(array $filters): Builder
    {
        $query = PurchaseOrder::query()->with(self::RELATIONS);

        $query = $this->filterService->applyAll($query, $filters);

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
     * @param  Builder<PurchaseOrder>  $query
     * @return array<string, mixed>
     */
    protected function paginate(Builder $query, int $perPage): array
    {
        $paginator = $query->paginate($perPage)->withQueryString();

        return [
            'purchaseOrders' => [
                'data' => array_map(
                    fn (PurchaseOrder $purchaseOrder) => $this->formatterService->format($purchaseOrder),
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
                'can_create' => $user->can('create', PurchaseOrder::class),
                'can_view_any' => $user->can('viewAny', PurchaseOrder::class),
                'can_import' => $user->can('import', PurchaseOrder::class),
                'can_export' => $user->can('export', PurchaseOrder::class),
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
