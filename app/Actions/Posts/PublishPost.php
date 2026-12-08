<?php

declare(strict_types=1);

namespace App\Actions\Posts;

use App\Models\Post;
use App\Models\User;
use App\Services\SlugService;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PublishPost
{
    public function __construct(private readonly SlugService $slugs)
    {
    }

    public function __invoke(Post $post, User $actor): Post
    {
        if ($post->category?->visibility !== Post::VISIBILITY_PUBLIC) {
            throw ValidationException::withMessages([
                'category' => 'Public articles must be in a public category.',
            ]);
        }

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
}