<?php

declare(strict_types=1);

namespace App\Actions\Posts;

use App\Models\Post;
use App\Models\User;

class UnpublishPost
{
    public function __invoke(Post $post, User $actor): Post
    {
        $post->forceFill([
            'visibility' => Post::VISIBILITY_INTERNAL,
            'published_at' => null,
            'updated_by' => $actor->id,
        ])->save();

        return $post;
    }
}
