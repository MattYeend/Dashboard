<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Models\Contract;
use App\Services\EscapesLikeValues;
use Illuminate\Database\Eloquent\Builder;

class FilterService
{
    use EscapesLikeValues;

    /**
     * Inject the required services into the filter service.
     */
    public function __construct(
        protected readonly ContractableTypeRegistryService $registry,
    ) {}

    /**
     * Apply a search filter to the query.
     *
     * @param  Builder<Contract>  $query
     * @return Builder<Contract>
     */
    public function applySearch(
        Builder $query,
        ?string $search
    ): Builder {
        if ($search === null || $search === '') {
            return $query;
        }

        $search = $this->escapeLikeValue($search);
        $pattern = "%{$search}%";

        return $query->where(function (Builder $q) use ($pattern): void {
            $q->whereRaw('contract_number ILIKE ?', [$pattern])
                ->orWhereRaw('title ILIKE ?', [$pattern])
                ->orWhereRaw('description ILIKE ?', [$pattern]);
        });
    }

    /**
     * Apply an exact match filter on an ID column. Non-numeric input is
     * ignored.
     *
     * @param  Builder<Contract>  $query
     * @return Builder<Contract>
     */
    public function applyId(
        Builder $query,
        string $column,
        int|string|null $id
    ): Builder {
        if ($id === null || ! ctype_digit((string) $id)) {
            return $query;
        }

        return $query->where($column, (int) $id);
    }

    /**
     * Filter by party type, using the short allow-listed key.
     *
     * @param  Builder<Contract>  $query
     * @return Builder<Contract>
     */
    public function applyContractableType(
        Builder $query,
        ?string $type
    ): Builder {
        $modelClass = $this->registry->modelClassForKey((string) $type);

        if ($modelClass === null) {
            return $query;
        }

        return $query->where('contractable_type', (new $modelClass)->getMorphClass());
    }

    /**
     * Apply all filters to the query.
     *
     * @param  Builder<Contract>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Contract>
     */
    public function applyAll(
        Builder $query,
        array $filters
    ): Builder {
        $query = $this->applySearch($query, $filters['search'] ?? null);
        $query = $this->applyId($query, 'status_id', $filters['status_id'] ?? null);
        $query = $this->applyId($query, 'owner_id', $filters['owner_id'] ?? null);

        return $this->applyContractableType($query, $filters['contractable_type'] ?? null);
    }
}
