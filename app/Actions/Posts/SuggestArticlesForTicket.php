<?php

declare(strict_types=1);

namespace App\Actions\Posts;

use App\Models\Post;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class SuggestArticlesForTicket
{
    private const LIMIT = 10;

    private const MAX_TERM_LENGTH = 100;

    /**
     * @return Collection<int, Post>
     */
    public function __invoke(Ticket $ticket, ?string $term): Collection
    {
        $term = trim((string) $term);
        $term = $term !== '' ? $term : $ticket->title;

        // Escape LIKE wildcards so a typed % or _ is matched literally.
        $like = '%'.addcslashes(Str::limit($term, self::MAX_TERM_LENGTH, ''), '%_\\').'%';

        return Post::query()
            ->where(function (Builder $query) use ($like): void {
                $query->where('title', 'like', $like)
                    ->orWhere('description', 'like', $like);
            })
            ->whereDoesntHave(
                'tickets',
                fn (Builder $query) => $query->where('tickets.id', $ticket->id)
            )
            ->orderByDesc('is_faq')
            ->orderBy('title')
            ->limit(self::LIMIT)
            ->get(['id', 'title', 'slug', 'visibility', 'is_faq']);
    }
}
