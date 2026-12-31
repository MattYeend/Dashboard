<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Models\Attachment;
use App\Models\Contract;
use App\Models\ContractStatus;
use App\Models\Organisation;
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
        'owner',
        'contractable',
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
        protected readonly ContractableTypeRegistryService $registry,
    ) {}

    /**
     * Get paginated contracts with filters.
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
     * Get a single contract, with its signed copies and the abilities the page needs.
     *
     * @return array<string, mixed>
     */
    public function getById(
        User $user,
        Contract $contract
    ): array {
        $contract->loadMissing([
            ...self::RELATIONS,
            'attachments.creator',
            'attachments.deleter',
        ]);

        $canUpdate = $user->can('update', $contract);

        return array_merge(
            ['contract' => $this->formatterService->format($contract)],
            ['attachments' => $contract->attachments
                ->map(fn (Attachment $attachment) => $this->attachmentFormatter->format($attachment))
                ->values()
                ->all()],
            ['abilities' => [
                'update' => $canUpdate,
                'delete' => $user->can('delete', $contract),
                'uploadSignedCopy' => $canUpdate && $user->can('create', Attachment::class),
                'deleteSignedCopy' => $canUpdate && $user->can('delete attachments'),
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
        $members = Organisation::current()?->activeUsers();

        return [
            'contractableTypes' => $this->registry->types(),
            'ownerOptions' => $members === null
                ? []
                : $members
                    ->orderBy('users.name')
                    ->get(['users.id', 'users.name'])
                    ->map(fn (User $user): array => ['value' => $user->id, 'label' => $user->name])
                    ->all(),
            'statuses' => ContractStatus::query()->orderBy('title')->get(['id', 'title', 'background_colour', 'text_colour']),
            'billingFrequencies' => config('contracts.billing_frequencies'),
            'currencies' => config('currencies.allowed'),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Contract>
     */
    protected function buildQuery(array $filters): Builder
    {
        $filters = $this->scalarFilters($filters);

        $query = $this->filterService->applyAll(
            Contract::query()->with(self::RELATIONS),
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
     * @param  Builder<Contract>  $query
     * @return array<string, mixed>
     */
    protected function paginate(
        Builder $query,
        int $perPage
    ): array {
        $paginator = $query->paginate($perPage)->withQueryString();

        return [
            'contracts' => [
                'data' => array_map(
                    fn (Contract $contract) => $this->formatterService->format($contract),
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
                'can_create' => $user->can('create', Contract::class),
                'can_view_any' => $user->can('viewAny', Contract::class),
                'can_export' => $user->can('export', Contract::class),
                'can_bulk_delete' => $user->can('bulkDelete', Contract::class),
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
