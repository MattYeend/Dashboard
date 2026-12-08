<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Post;
use App\Models\PostTicket;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PostTicket>
 */
class PostTicketFactory extends Factory
{
    protected $model = PostTicket::class;

    /**
     * Attributes are resolved in order, so the organisation and post
     * are derived from the ticket created first.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ticket_id' => Ticket::factory(),
            'organisation_id' => fn (array $attributes): ?int => Ticket::query()
                ->withoutGlobalScopes()
                ->find($attributes['ticket_id'])
                ?->organisation_id,
            'post_id' => fn (array $attributes) => Post::factory()->state([
                'organisation_id' => $attributes['organisation_id'],
            ]),
            'linked_by' => null,
        ];
    }

    /**
     * Record which agent linked the article.
     */
    public function linkedBy(User $user): static
    {
        return $this->state(fn (): array => ['linked_by' => $user->id]);
    }

    /**
     * Link an existing article and ticket, keeping the organisation consistent.
     */
    public function between(Post $post, Ticket $ticket): static
    {
        return $this->state(fn (): array => [
            'post_id' => $post->id,
            'ticket_id' => $ticket->id,
            'organisation_id' => $ticket->organisation_id,
        ]);
    }
}
