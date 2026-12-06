<?php

declare(strict_types=1);

namespace App\Services\Contacts;

use App\Models\Activity;
use App\Models\Contact;
use App\Models\Tag;
use App\Models\User;
use App\Services\Activities\PolicyAuthorisationService as ActivityPolicyAuthorisationService;
use App\Services\TrashFilterService;
use Illuminate\Database\Eloquent\Builder;

class QueryService
{
    /**
     * Inject the required services into the query service.
     */
    public function __construct(
        protected readonly SortingService $sortingService,
        protected readonly TrashFilterService $trashFilterService,
        protected readonly FilterService $filterService,
        protected readonly FormatterService $formatterService,
        protected readonly ContactableTypeRegistryService $registry,
        protected readonly ActivityPolicyAuthorisationService $activityPolicy
    ) {}

    /**
     * Get paginated contacts with filters.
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
     * Get a single contact by ID.
     */
    public function getById(User $user, Contact $contact): array
    {
        $contact->loadMissing([
            'contactable',
            'tags',
            'creator',
            'updater',
            'deleter',
            'restorer',
        ]);

        return array_merge(
            [
                'contact' => $this->formatterService->format($contact),
                'activity_permissions_meta' => [
                    'can_create' => $user->can('create', Activity::class),
                    'can_export' => $this->activityPolicy->canExport($user, $contact->id),
                ],
                'interaction_log_permissions_meta' => [
                    'can_create' => $user->can('create interaction logs'),
                ],
            ],
            $this->getFormData(),
            $this->getPermissions($user),
            $this->baseData(),
        );
    }

    /**
     * Get the data needed to render the "Create Contact" form.
     */
    public function getFormData(): array
    {
        return [
            'contactableTypes' => $this->registry->types(),
            'tags' => Tag::orderBy('name')->get([
                'id',
                'name',
            ]),
        ];
    }

    /**
     * Get the "owner" options for a given contactable type, for the dependent dropdown on the Create/Edit contact form.
     */
    public function getContactableOptions(string $type): array
    {
        return $this->registry->optionsFor($type);
    }

    /**
     * Build the base query with filters.
     */
    protected function buildQuery(array $filters): Builder
    {
        $query = Contact::query()->with([
            'contactable',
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
     * Paginate the query and return as plain array.
     */
    protected function paginate(
        Builder $query,
        int $perPage
    ): array {
        $paginator = $query->paginate($perPage)->withQueryString();

        /** @var array<int, Contact> $items */
        $items = $paginator->items();

        return [
            'contacts' => [
                'data' => array_map(
                    fn (Contact $contact) => $this->formatterService->format($contact),
                    $items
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
                'can_create' => $user->can('create', Contact::class),
                'can_view_any' => $user->can('viewAny', Contact::class),
                'can_export' => $user->can('export', Contact::class),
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
            'contactableTypes' => $this->registry->types(),
        ];
    }

    /**
     * Apply trash filtering and sorting to the query.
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
            $filters['sort_by'] ?? 'email',
            $filters['sort_direction'] ?? 'asc'
        );
    }
}
