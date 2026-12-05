<?php

declare(strict_types=1);

namespace App\Services\TimeEntries;

use App\Models\User;
use App\Services\EscapesLikeValues;
use Illuminate\Database\Eloquent\Model;

class TimeableSearchService
{
    use EscapesLikeValues;

    /**
     * The column searched and shown for each allowed work item key.
     *
     * @var array<string, string>
     */
    private const LABEL_COLUMNS = [
        'task' => 'title',
        'project' => 'name',
        'ticket' => 'title',
    ];

    /**
     * Maximum number of options returned to the form.
     */
    private const LIMIT = 20;

    /**
     * Inject the required services into the search service.
     */
    public function __construct(
        protected readonly TimeableTypeRegistryService $timeableRegistry,
    ) {}

    /**
     * Find work items the actor may log time against.
     *
     * The model's global scope limits the query to the current organisation,
     * soft deleted rows are excluded, and each row is checked against the
     * 'view' policy so the list never reveals more than the actor can open.
     *
     * @return array<int, array{id: int, label: string}>
     */
    public function search(string $type, ?string $term, User $actor): array
    {
        $class = $this->timeableRegistry->classFor($type);
        $column = self::LABEL_COLUMNS[$type] ?? null;

        if ($class === null || $column === null) {
            return [];
        }

        $query = $class::query()->with('creator');
        $term = trim((string) $term);

        if ($term !== '') {
            $query->where($column, 'like', '%'.$this->escapeLikeValue($term).'%');
        }

        return $query
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get()
            ->filter(fn (Model $item): bool => $actor->can('view', $item))
            ->map(fn (Model $item): array => [
                'id' => (int) $item->getKey(),
                'label' => (string) $item->getAttribute($column),
            ])
            ->values()
            ->all();
    }
}
