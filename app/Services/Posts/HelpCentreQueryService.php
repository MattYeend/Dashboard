<?php

declare(strict_types=1);

namespace App\Services\Posts;

use App\Models\Category;
use App\Models\Post;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class HelpCentreQueryService
{
    private const PER_PAGE = 15;

    private const MAX_TERM_LENGTH = 100;

    private const MAX_FAQS = 20;

    /**
     * Safety cap on the articles listed on the home page. Visitors can use
     * search beyond this.
     */
    private const MAX_INDEX_ARTICLES = 500;

    /**
     * Escape character declared in the SQL, so LIKE behaves the same on
     * MySQL, PostgreSQL and SQLite (SQLite has no default escape character).
     */
    private const ESCAPE = '!';

    /**
     * Get the public categories that have at least one public article.
     *
     * Built from the public articles. `scopePublicVisible` guarantees every
     * category on a visible article is public, so no internal category can
     * appear here.
     *
     * @return array<int, array{id: int, name: string, posts: array<int, array<string, mixed>>}>
     */
    public function categories(): array
    {
        $posts = Post::query()
            ->publicVisible()
            ->with([
                'categories' => fn ($query) => $query->select('categories.id', 'categories.name'),
            ])
            ->orderByDesc('is_faq')
            ->orderBy('title')
            ->limit(self::MAX_INDEX_ARTICLES)
            ->get(['id', 'title', 'slug', 'is_faq']);

        $groups = [];

        foreach ($posts as $post) {
            foreach ($post->categories as $category) {
                /** @var Category $category */
                $groups[$category->id] ??= [
                    'id' => (int) $category->id,
                    'name' => (string) $category->name,
                    'posts' => [],
                ];

                $groups[$category->id]['posts'][] = $this->summary($post);
            }
        }

        usort(
            $groups,
            fn (array $a, array $b): int => strcasecmp($a['name'], $b['name'])
        );

        return $groups;
    }

    /**
     * Get the public FAQ articles.
     *
     * @return array<int, array<string, mixed>>
     */
    public function faqs(): array
    {
        return Post::query()
            ->publicVisible()
            ->where('is_faq', true)
            ->orderBy('title')
            ->limit(self::MAX_FAQS)
            ->get(['id', 'title', 'slug', 'is_faq'])
            ->map(fn (Post $post): array => $this->summary($post))
            ->all();
    }

    /**
     * Search the public articles.
     *
     * @return array{data: array<int, array<string, mixed>>, links: array<int, mixed>, meta: array<string, int|null>}
     */
    public function search(string $term): array
    {
        $pattern = $this->likePattern(Str::limit($term, self::MAX_TERM_LENGTH, ''));

        $paginator = Post::query()
            ->publicVisible()
            ->where(function (Builder $query) use ($pattern): void {
                $query->whereRaw("LOWER(posts.title) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(posts.description) LIKE ? ESCAPE '!'", [$pattern]);
            })
            ->orderByDesc('is_faq')
            ->orderBy('title')
            ->orderBy('id')
            ->paginate(self::PER_PAGE, ['id', 'title', 'slug', 'is_faq'])
            ->withQueryString();

        return [
            'data' => collect($paginator->items())
                ->map(fn (Post $post): array => $this->summary($post))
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
        ];
    }

    /**
     * Find one public article by slug, or fail with a 404.
     *
     * The same 404 covers "does not exist" and "is not public".
     */
    public function find(string $slug): Post
    {
        return Post::query()
            ->publicVisible()
            ->where('slug', $slug)
            ->firstOrFail(['id', 'title', 'slug', 'description', 'published_at']);
    }

    /**
     * Get the safe public fields of an article.
     *
     * @return array<string, mixed>
     */
    private function summary(Post $post): array
    {
        return [
            'id' => (int) $post->id,
            'title' => (string) $post->title,
            'slug' => (string) $post->slug,
            'is_faq' => (bool) $post->is_faq,
        ];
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
