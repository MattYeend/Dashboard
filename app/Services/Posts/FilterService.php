<?php

declare(strict_types=1);

namespace App\Services\Posts;

use App\Models\Post;
use App\Services\EscapesLikeValues;
use Illuminate\Database\Eloquent\Builder;

class FilterService
{
    use EscapesLikeValues;

    /**
     * Apply a search filter to the query.
     *
     * @param  Builder<Post>  $query
     * @return Builder<Post>
     */
    public function applySearch(Builder $query, ?string $search): Builder
    {
        if ($search === null) {
            return $query;
        }

        $search = $this->escapeLikeValue($search);

        return $query->where(function (Builder $q) use ($search): void {
            $q->where('title', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%");
        });
    }

    /**
     * Apply a visibility filter to the query.
     *
     * Anything other than a known visibility value is ignored.
     *
     * @param  Builder<Post>  $query
     * @return Builder<Post>
     */
    public function applyVisibility(Builder $query, mixed $visibility): Builder
    {
        if (! is_string($visibility) || ! in_array($visibility, [
            Post::VISIBILITY_PUBLIC,
            Post::VISIBILITY_INTERNAL,
        ], true)) {
            return $query;
        }

        return $query->where('visibility', $visibility);
    }

    /**
     * Apply an FAQ filter to the query.
     *
     * Accepts 1, 0, true and false. Anything else is ignored.
     *
     * @param  Builder<Post>  $query
     * @return Builder<Post>
     */
    public function applyFaq(Builder $query, mixed $isFaq): Builder
    {
        if ($isFaq === null || $isFaq === '' || is_array($isFaq)) {
            return $query;
        }

        $flag = filter_var($isFaq, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($flag === null) {
            return $query;
        }

        return $query->where('is_faq', $flag);
    }

    /**
     * Apply all filters to the query.
     *
     * @param  Builder<Post>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Post>
     */
    public function applyAll(Builder $query, array $filters): Builder
    {
        $query = $this->applySearch($query, $filters['search'] ?? null);
        $query = $this->applyVisibility($query, $filters['visibility'] ?? null);

        return $this->applyFaq($query, $filters['is_faq'] ?? null);
    }
}
