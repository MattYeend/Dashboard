<?php

declare(strict_types=1);

namespace App\Actions\Posts;

use App\Models\Post;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;

class UnlinkPostFromTicket
{
    public function __invoke(Post $post, Ticket $ticket, User $actor): void
    {
        if ($post->organisation_id !== $ticket->organisation_id) {
            throw (new ModelNotFoundException())->setModel(Post::class, [$post->getKey()]);
        }

        Gate::forUser($actor)->authorize('linkArticle', $ticket);

        $ticket->knowledgeBaseArticles()->detach($post->id);
    }
}