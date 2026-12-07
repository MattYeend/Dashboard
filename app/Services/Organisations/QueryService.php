<?php

declare(strict_types=1);

namespace App\Services\Organisations;

use App\Models\Organisation;
use App\Models\User;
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
        protected readonly PolicyAuthorisationService $authorisation,
    ) {}

    /**
     * Get paginated organisations with filters.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getPaginated(User $user, array $filters = []): array
    {
        $query = $this->buildQuery($filters);
        $paginated = $this->paginate($query, max(1, min((int) ($filters['per_page'] ?? 15), 100)));

        return array_merge(
            $paginated,
            $this->getPermissions($user),
            $this->baseData(),
        );
    }

    /**
     * Get a single organisation by ID.
     *
     * @return array<string, mixed>
     */
    /**
     * Get a single organisation's formatted data, given an
     * already-resolved model (via route-model binding in the
     * controller, avoiding a second lookup query for the same row).
     *
     * @return array<string, mixed>
     */
    public function getById(User $user, Organisation $organisation): array
    {
        $organisation->loadMissing([
            'creator',
            'updater',
            'deleter',
            'restorer',
        ]);

        return array_merge(
            [
                'organisation' => $this->formatterService->format($organisation),
                'canEdit' => $user->can('update', $organisation),
                'can_switch' => $user->can('switch', $organisation),
                'can_remove_member' => $user->can('removeMember', $organisation),
                'can_view_billing' => $user->can('viewBilling', $organisation),
                'can_invite' => $user->can('invite', $organisation),
                'assignable_roles' => $this->authorisation->assignableRolesFor(
                    $user,
                    $organisation
                ),
            ],
            ['members' => $this->formatterService->formatMembers($organisation)],
            $this->getPermissions($user),
            $this->baseData(),
        );
    }

    /**
     * Build the base query with filters.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Organisation>
     */
    protected function buildQuery(array $filters): Builder
    {
        $query = Organisation::query()
            ->withCount('users')
            ->with([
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
     * @param  Builder<Organisation>  $query
     * @return array<string, mixed>
     */
    protected function paginate(Builder $query, int $perPage): array
    {
        $paginator = $query->paginate($perPage)->withQueryString();

        return [
            'organisations' => [
                'data' => array_map(
                    fn (Organisation $organisation) => $this->formatterService->format($organisation),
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
                'can_create' => $user->can('create', Organisation::class),
                'can_view_any' => $user->can('viewAny', Organisation::class),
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
     * @param  Builder<Organisation>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Organisation>
     */
    private function applySorting(Builder $query, array $filters): Builder
    {
        $query = $this->trashFilterService->applyFilter($query, $filters['trashed'] ?? null);

        return $this->sortingService->applySorting(
            $query,
            $filters['sort_by'] ?? 'name',
            $filters['sort_direction'] ?? 'asc'
        );
    }
}
