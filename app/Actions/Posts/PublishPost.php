<?php

declare(strict_types=1);

namespace App\Actions\Posts;

use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use App\Services\SlugService;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PublishPost
{
    public function __construct(private readonly SlugService $slugs) {}

    public function __invoke(Post $post, User $actor): Post
    {
        $this->assertOnlyPublicCategories($post);

        $post->forceFill([
            'visibility' => Post::VISIBILITY_PUBLIC,
            'slug' => $post->slug ?: $this->slugs->generateUnique(
                Post::class,
                Str::limit($post->title, 80, ''),
                $post->id,
                'slug',
                ['organisation_id' => $post->organisation_id],
            ),
            'published_at' => $post->published_at ?? now(),
            'updated_by' => $actor->id,
        ])->save();

        return $post;
    }

    /**
     * A public article needs at least one category, and none of them may be internal.
     *
     * @throws ValidationException
     */
    private function assertOnlyPublicCategories(Post $post): void
    {
        $hasCategories = $post->categories()->exists();

        $hasNonPublicCategory = $post->categories()
            ->where('visibility', '!=', Category::VISIBILITY_PUBLIC)
            ->exists();

        if (! $hasCategories || $hasNonPublicCategory) {
            throw ValidationException::withMessages([
                'categories' => 'Public articles must only be in public categories.',
            ]);
        }
    }
}
