<?php

declare(strict_types=1);

namespace App\Actions\Posts;

use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class ApplyPostVisibility
{
    public function __construct(
        private readonly PublishPost $publish,
        private readonly UnpublishPost $unpublish,
    ) {}

    public function __invoke(Post $post, User $actor, ?string $visibility): Post
    {
        // Reload so a freshly created post reports its database default.
        $current = (string) $post->refresh()->visibility;

        if ($visibility === null || $visibility === $current) {
            return $post;
        }

        Gate::forUser($actor)->authorize('publish', $post);

        return $visibility === Post::VISIBILITY_PUBLIC
            ? ($this->publish)($post, $actor)
            : ($this->unpublish)($post, $actor);
    }
}
