<?php

declare(strict_types=1);

namespace App\Actions\Posts;

use App\Models\Post;
use Illuminate\Support\Facades\Cache;

class RecordArticleVote
{
    /**
     * Record a helpful or not helpful vote, once per visitor and article a day.
     *
     * Returns false when this visitor has already voted on the article.
     */
    public function __invoke(Post $post, bool $helpful, ?string $ip): bool
    {
        // An HMAC with the application key: no raw IP address is stored, and
        // the key cannot be reversed by trying every IPv4 address.
        $key = 'help-vote:'.hash_hmac(
            'sha256',
            ((string) $ip).'|'.$post->id,
            (string) config('app.key')
        );

        if (! Cache::add($key, true, now()->addDay())) {
            return false;
        }

        // A query builder increment, not the model's. The model version fires
        // the `updated` event, which would write an audit entry for an
        // anonymous visitor.
        Post::query()
            ->whereKey($post->id)
            ->increment($helpful ? 'helpful_count' : 'unhelpful_count');

        return true;
    }
}
