<?php

declare(strict_types=1);

namespace App\Services\Companies;

use App\Models\Activity;
use App\Models\Company;
use App\Models\Industry;
use App\Models\Organisation;
use App\Models\Tag;
use App\Models\User;
use App\Services\Activities\PolicyAuthorisationService as ActivityPolicyAuthorisationService;
use App\Services\Contacts\FormatterService as ContactFormatterService;
use App\Services\Deals\FormatterService as DealFormatterService;
use App\Services\Orders\FormatterService as OrderFormatterService;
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
        'industry',
        'accountManager',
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
        protected readonly ContactFormatterService $contactFormatterService,
        protected readonly OrderFormatterService $orderFormatterService,
        protected readonly DealFormatterService $dealFormatterService,
        protected readonly ActivityPolicyAuthorisationService $activityPolicy,
    ) {}

    /**
     * Get paginated companies with filters.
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
     * Get a single company by ID, with the dropdown data needed by the edit form.
     *
     * @return array<string, mixed>
     */
    public function getById(User $user, Company $company): array
    {
        $company->loadMissing(self::RELATIONS);

        return array_merge(
            ['company' => $this->formatterService->format($company)],
            $this->getActivityMeta($user, $company),
            $this->getRelatedSummaries($company),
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
        return [
            'industries' => Industry::orderBy('title')->get([
                'id',
                'title',
            ]),
            'tags' => Tag::orderBy('name')->get([
                'id',
                'name',
            ]),
            'users' => (Organisation::current()?->activeUsers()
                ?? User::query()->whereRaw('1 = 0'))
                ->orderBy('users.name')
                ->get(['users.id', 'users.name']),
        ];
    }

    /**
     * Get a capped, recent slice of related contacts, orders and deals for the Show page widget.
     *
     * @return array<string, mixed>
     */
    public function getRelatedSummaries(Company $company): array
    {
        $company->loadMissing([
            'contacts' => fn ($query) => $query->latest()->limit(5),
            'orders' => fn ($query) => $query->with('status')->latest('ordered_at')->limit(5),
            'deals' => fn ($query) => $query->with(['stage', 'status'])->latest()->limit(5),
        ]);

        return [
            'related_contacts' => $company->contacts
                ->map(fn ($contact) => $this->contactFormatterService->format($contact))
                ->all(),
            'related_orders' => $company->orders
                ->map(fn ($order) => $this->orderFormatterService->format($order))
                ->all(),
            'related_deals' => $company->deals
                ->map(fn ($deal) => $this->dealFormatterService->format($deal))
                ->all(),
        ];
    }

    /**
     * Build the base query with filters.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Company>
     */
    protected function buildQuery(array $filters): Builder
    {
        $query = Company::query()->with(self::RELATIONS);

        $query = $this->filterService->applyAll($query, $filters);

        return $this->applySorting($query, $filters);
    }

    /**
     * Paginate the query and return as a plain array.
     *
     * @param  Builder<Company>  $query
     * @return array<string, mixed>
     */
    protected function paginate(
        Builder $query,
        int $perPage
    ): array {
        $paginator = $query->paginate($perPage)->withQueryString();

        return [
            'companies' => [
                'data' => $paginator->getCollection()
                    ->map(fn (Company $company): array => $this->formatterService->format($company))
                    ->all(),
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
                'can_create' => $user->can('create', Company::class),
                'can_view_any' => $user->can('viewAny', Company::class),
                'can_export' => $user->can('export', Company::class),
            ],
        ];
    }

    /**
     * Get the activity and interaction log permissions for a company.
     *
     * @return array<string, mixed>
     */
    protected function getActivityMeta(User $user, Company $company): array
    {
        return [
            'activity_permissions_meta' => [
                'can_create' => $user->can('create', Activity::class),
                'can_export' => $this->activityPolicy->canExport($user, $company->id),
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
     * @param  Builder<Company>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Company>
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
            $filters['sort_by'] ?? 'name',
            $filters['sort_direction'] ?? 'asc'
        );
    }
}
