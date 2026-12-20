<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrderItems;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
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
        'purchaseOrder',
        'product',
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
     * Get paginated purchase order items for a purchase order, with filters.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getPaginated(
        User $user,
        PurchaseOrder $purchaseOrder,
        array $filters = []
    ): array {
        $query = $this->buildQuery($purchaseOrder, $filters);
        $paginated = $this->paginate(
            $query,
            max(1, min((int) ($filters['per_page'] ?? 15), 100))
        );

        return array_merge(
            $paginated,
            $this->getPermissions($user),
            $this->baseData($purchaseOrder),
        );
    }

    /**
     * Get a single purchase order item by model.
     *
     * @return array<string, mixed>
     */
    public function getById(User $user, PurchaseOrder $purchaseOrder, PurchaseOrderItem $purchaseOrderItem): array
    {
        $purchaseOrderItem->loadMissing(self::RELATIONS);

        return array_merge(
            ['purchaseOrderItem' => $this->formatterService->format($purchaseOrderItem)],
            $this->getPermissions($user),
            $this->baseData($purchaseOrder),
        );
    }

    /**
     * Get data needed to populate create and edit forms.
     *
     * @return array<string, mixed>
     */
    public function getFormData(PurchaseOrder $purchaseOrder): array
    {
        return [
            'purchaseOrder' => $this->purchaseOrderSummary($purchaseOrder),
            'productOptions' => Product::query()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Product $product): array => ['value' => $product->id, 'label' => $product->name])
                ->all(),
        ];
    }

    /**
     * Build the base query for the purchase order with filters and sorting.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<PurchaseOrderItem>
     */
    protected function buildQuery(PurchaseOrder $purchaseOrder, array $filters): Builder
    {
        $query = PurchaseOrderItem::query()
            ->with(self::RELATIONS)
            ->where('purchase_order_id', $purchaseOrder->id);

        $query = $this->filterService->applyAll($query, $filters);

        return $this->applySorting($query, $filters);
    }

    /**
     * Paginate the query and return as a plain array.
     *
     * @param  Builder<PurchaseOrderItem>  $query
     * @return array<string, mixed>
     */
    protected function paginate(
        Builder $query,
        int $perPage
    ): array {
        $paginator = $query->paginate($perPage)->withQueryString();

        return [
            'purchaseOrderItems' => [
                'data' => array_map(
                    fn (PurchaseOrderItem $purchaseOrderItem) => $this->formatterService->format($purchaseOrderItem),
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
                'can_create' => $user->can('create', PurchaseOrderItem::class),
                'can_view_any' => $user->can('viewAny', PurchaseOrderItem::class),
                'can_import' => $user->can('import', PurchaseOrderItem::class),
                'can_export' => $user->can('export', PurchaseOrderItem::class),
            ],
        ];
    }

    /**
     * Get base data for the view.
     *
     * @return array<string, mixed>
     */
    protected function baseData(PurchaseOrder $purchaseOrder): array
    {
        return [
            'purchaseOrder' => $this->purchaseOrderSummary($purchaseOrder),
            'sort_fields' => $this->sortingService->getAvailableSortFields(),
            'trash_filters' => $this->trashFilterService->getFilterOptions(),
        ];
    }

    /**
     * The small slice of the parent the item pages need.
     *
     * @return array<string, mixed>
     */
    private function purchaseOrderSummary(PurchaseOrder $purchaseOrder): array
    {
        return [
            'id' => $purchaseOrder->id,
            'po_number' => $purchaseOrder->po_number,
        ];
    }

    /**
     * Apply trash filtering and sorting to the query.
     *
     * @param  Builder<PurchaseOrderItem>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<PurchaseOrderItem>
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
            $filters['sort_by'] ?? 'position',
            $filters['sort_direction'] ?? 'asc'
        );
    }
}
