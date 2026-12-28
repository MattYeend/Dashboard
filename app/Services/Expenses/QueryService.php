<?php

declare(strict_types=1);

namespace App\Services\Expenses;

use App\Models\Attachment;
use App\Models\Expense;
use App\Models\ExpenseStatus;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Attachments\FormatterService as AttachmentFormatterService;
use App\Services\TrashFilterService;
use Illuminate\Database\Eloquent\Builder;

class QueryService
{
    /**
     * Relations eager loaded to avoid N+1 queries under strict mode.
     */
    private const RELATIONS = [
        'claimant',
        'supplier',
        'purchaseOrder',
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
        protected readonly AttachmentFormatterService $attachmentFormatter,
        protected readonly TransitionService $transitions,
    ) {}

    /**
     * Get paginated expenses with filters.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getPaginated(
        User $actor,
        array $filters = []
    ): array {
        $filters = $this->scalarFilters($filters);

        return array_merge(
            $this->paginate(
                $this->buildQuery($filters),
                max(1, min((int) ($filters['per_page'] ?? 15), 100))
            ),
            $this->getFormData(),
            $this->getPermissions($actor),
            $this->baseData(),
        );
    }

    /**
     * Get a single expense, with its receipts and the abilities the page needs.
     *
     * @return array<string, mixed>
     */
    public function getById(
        User $user,
        Expense $expense
    ): array {
        $expense->loadMissing([
            ...self::RELATIONS,
            'attachments.creator',
            'attachments.deleter',
        ]);

        $canUpdate = $user->can('update', $expense);

        return array_merge(
            ['expense' => $this->formatterService->format($expense)],
            ['attachments' => $expense->attachments
                ->map(fn (Attachment $attachment) => $this->attachmentFormatter->format($attachment))
                ->values()
                ->all()],
            ['abilities' => [
                'update' => $canUpdate,
                'delete' => $user->can('delete', $expense),
                'uploadReceipt' => $canUpdate && $user->can('create', Attachment::class),
                'deleteReceipt' => $canUpdate && $user->can('delete attachments'),
                ...$this->transitions->availableActions($expense, $user),
            ]],
            $this->getFormData(),
            $this->getPermissions($user),
            $this->baseData(),
        );
    }

    /**
     * Get the options for the filters and the Create/Edit form. Every lookup is
     * tenant scoped through BelongsToOrganisation.
     *
     * @return array<string, mixed>
     */
    public function getFormData(): array
    {
        return [
            'supplierOptions' => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'purchaseOrderOptions' => PurchaseOrder::query()->orderBy('po_number')->get(['id', 'po_number']),
            'statuses' => ExpenseStatus::query()->orderBy('title')->get(['id', 'title', 'background_colour', 'text_colour']),
            'categories' => config('expenses.categories'),
            'paymentMethods' => config('expenses.payment_methods'),
            'currencies' => config('currencies.allowed'),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Expense>
     */
    protected function buildQuery(array $filters): Builder
    {
        $filters = $this->scalarFilters($filters);

        $query = $this->filterService->applyAll(
            Expense::query()->with(self::RELATIONS),
            $filters
        );

        $query = $this->trashFilterService->applyFilter($query, $filters['trashed'] ?? null);

        return $this->sortingService->applySorting(
            $query,
            $filters['sort_by'] ?? 'created_at',
            $filters['sort_direction'] ?? 'desc'
        );
    }

    /**
     * @param  Builder<Expense>  $query
     * @return array<string, mixed>
     */
    protected function paginate(
        Builder $query,
        int $perPage
    ): array {
        $paginator = $query->paginate($perPage)->withQueryString();

        return [
            'expenses' => [
                'data' => array_map(
                    fn (Expense $expense) => $this->formatterService->format($expense),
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
     * @return array<string, mixed>
     */
    protected function getPermissions(User $user): array
    {
        return [
            'permissions_meta' => [
                'can_create' => $user->can('create', Expense::class),
                'can_view_any' => $user->can('viewAny', Expense::class),
                'can_export' => $user->can('export', Expense::class),
                'can_bulk_delete' => $user->can('bulkDelete', Expense::class),
                'can_approve' => $user->can('approve expense'),
                'submitted_status_id' => ExpenseStatus::query()
                    ->where('system_key', ExpenseStatus::KEY_SUBMITTED)
                    ->value('id'),
            ],
        ];
    }

    /**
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
     * Replace any non-scalar query value with null, so that crafted input
     * such as sort_by[]=x never reaches a typed argument.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function scalarFilters(array $filters): array
    {
        return array_map(
            static fn (mixed $value): mixed => is_scalar($value) ? $value : null,
            $filters
        );
    }
}
