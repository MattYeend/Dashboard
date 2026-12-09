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

    private const MAX_KEYWORDS = 5;

    private const MIN_KEYWORD_LENGTH = 3;

    /**
     * Escape character declared in the SQL, so LIKE behaves the same on
     * MySQL, PostgreSQL and SQLite (SQLite has no default escape character).
     */
    private const ESCAPE = '!';

    private const STOP_WORDS = [
        'and',
        'are',
        'can',
        'cannot',
        'for',
        'from',
        'has',
        'have',
        'how',
        'not',
        'that',
        'the',
        'this',
        'with',
        'you',
        'your',
    ];

    /**
     * Suggest articles for a ticket.
     *
     * A typed term is matched as one phrase. With no term, any keyword from
     * the ticket title may match.
     *
     * @return Collection<int, Post>
     */
    public function __invoke(Ticket $ticket, ?string $term): Collection
    {
        $patterns = $this->patterns(trim((string) $term), $ticket);

        if ($patterns === []) {
            return new Collection;
        }

        return Post::query()
            ->where(function (Builder $query) use ($patterns): void {
                foreach ($patterns as $pattern) {
                    $query->orWhereRaw("LOWER(posts.title) LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("LOWER(posts.description) LIKE ? ESCAPE '!'", [$pattern]);
                }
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

    /**
     * Build the LIKE patterns to search for.
     *
     * @return array<int, string>
     */
    private function patterns(string $term, Ticket $ticket): array
    {
        if ($term !== '') {
            return [
                $this->likePattern(Str::limit($term, self::MAX_TERM_LENGTH, '')),
            ];
        }

        return array_map(
            fn (string $keyword): string => $this->likePattern($keyword),
            $this->keywords((string) $ticket->title)
        );
    }

    /**
     * Pull the meaningful words out of a ticket title.
     *
     * @return array<int, string>
     */
    private function keywords(string $title): array
    {
        $words = preg_split(
            '/[^\p{L}\p{N}]+/u',
            Str::lower($title),
            -1,
            PREG_SPLIT_NO_EMPTY
        ) ?: [];

        $words = array_filter(
            $words,
            fn (string $word): bool => Str::length($word) >= self::MIN_KEYWORD_LENGTH
                && ! in_array($word, self::STOP_WORDS, true)
        );

        return array_slice(array_values(array_unique($words)), 0, self::MAX_KEYWORDS);
    }

    /**
     * Escape LIKE wildcards so a typed %, _ or ! is matched literally.
     *
     * The escape character is replaced first so it is not doubled twice.
     */
    private function likePattern(string $value): string
    {
        $escaped = str_replace(
            [self::ESCAPE, '%', '_'],
            [self::ESCAPE.self::ESCAPE, self::ESCAPE.'%', self::ESCAPE.'_'],
            Str::lower($value)
        );

        return '%'.$escaped.'%';
    }
}
