<?php

declare(strict_types=1);

namespace App\Services\Deals;

use App\Models\Activity;
use App\Models\Company;
use App\Models\Deal;
use App\Models\DealStatus;
use App\Models\Invoice;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Tag;
use App\Models\User;
use App\Services\Activities\PolicyAuthorisationService as ActivityPolicyAuthorisationService;
use App\Services\TrashFilterService;
use Illuminate\Database\Eloquent\Builder;

class QueryService
{
    /**
     * Relations eager loaded for the index, show and edit views.
     *
     * @var list<string>
     */
    private const RELATIONS = [
        'pipeline',
        'stage',
        'status',
        'company',
        'invoice',
        'tags',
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
        protected readonly ActivityPolicyAuthorisationService $activityPolicy
    ) {}

    /**
     * Get paginated deals with filters.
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
     * Get a single deal by ID.
     *
     * @return array<string, mixed>
     */
    public function getById(User $user, Deal $deal): array
    {
        $deal->loadMissing(self::RELATIONS);

        return array_merge(
            ['deal' => $this->formatterService->format($deal)],
            $this->getPermissions($user),
            $this->baseData(),
        );
    }

    /**
     * Get all data required by the Deals/Show page.
     *
     * Extends the base deal payload with the activity and interaction
     * log permissions used by the Show page widgets.
     *
     * @return array<string, mixed>
     */
    public function getShowData(User $user, Deal $deal): array
    {
        return array_merge(
            $this->getById($user, $deal),
            $this->getActivityMeta($user, $deal),
        );
    }

    /**
     * Get dropdown data required by the deal create/edit forms.
     *
     * @return array<string, mixed>
     */
    public function getFormData(): array
    {
        return [
            'pipelines' => Pipeline::orderBy('title')->get([
                'id',
                'title',
            ]),
            'pipeline_stages' => PipelineStage::orderBy('position')->get([
                'id',
                'pipeline_id',
                'title',
            ]),
            'deal_statuses' => DealStatus::orderBy('title')->get([
                'id',
                'title',
                'system_key',
                'background_colour',
                'text_colour',
            ]),
            'companies' => Company::orderBy('name')->get([
                'id',
                'name',
            ]),
            'invoices' => Invoice::orderBy('invoice_number')->get([
                'id',
                'invoice_number',
            ]),
            'tags' => Tag::orderBy('name')->get([
                'id',
                'name',
            ]),
        ];
    }

    /**
     * Build the base query with filters.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Deal>
     */
    protected function buildQuery(array $filters): Builder
    {
        $query = Deal::query()->with(self::RELATIONS);

        $query = $this->filterService->applyAll($query, $filters);

        return $this->applySorting($query, $filters);
    }

    /**
     * Paginate the query and return as plain array.
     *
     * @param  Builder<Deal>  $query
     * @return array<string, mixed>
     */
    protected function paginate(
        Builder $query,
        int $perPage
    ): array {
        $paginator = $query->paginate($perPage)->withQueryString();

        return [
            'deals' => [
                'data' => array_map(
                    fn (Deal $deal) => $this->formatterService->format($deal),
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
                'can_create' => $user->can('create', Deal::class),
                'can_view_any' => $user->can('viewAny', Deal::class),
                'can_export' => $user->can('export', Deal::class),
            ],
        ];
    }

    /**
     * Get the activity and interaction log permissions for a deal.
     *
     * @return array<string, mixed>
     */
    protected function getActivityMeta(User $user, Deal $deal): array
    {
        return [
            'activity_permissions_meta' => [
                'can_create' => $user->can('create', Activity::class),
                'can_export' => $this->activityPolicy->canExport($user, $deal->id),
            ],
            'interaction_log_permissions_meta' => [
                'can_create' => $user->can('create interaction logs'),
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
     * Apply sorting and trash filtering to the query.
     *
     * @param  Builder<Deal>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Deal>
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