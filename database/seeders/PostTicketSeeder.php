<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Post;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;

class PostTicketSeeder extends Seeder
{
    /**
     * Ticket title => titles of the articles that help resolve it.
     *
     * @var array<string, array<int, string>>
     */
    private const LINKS = [
        'Unable to log in' => [
            'How to reset your password',
            'Troubleshooting sign in problems',
        ],
        'Invoice has not arrived' => [
            'Where to find your invoices',
            'Billing frequently asked questions',
        ],
        'How do I export my data?' => [
            'Exporting your data',
        ],
        'Two factor authentication not working' => [
            'Setting up two factor authentication',
            'Troubleshooting sign in problems',
        ],
        'Need to change account email address' => [
            'Updating your account details',
        ],
    ];

    public function run(): void
    {
        foreach (self::LINKS as $ticketTitle => $postTitles) {
            $tickets = Ticket::query()
                ->withoutGlobalScopes()
                ->where('title', $ticketTitle)
                ->get();

            foreach ($tickets as $ticket) {
                $this->linkTicket($ticket, $postTitles);
            }
        }
    }

    /**
     * @param  array<int, string>  $postTitles
     */
    private function linkTicket(Ticket $ticket, array $postTitles): void
    {
        $posts = Post::query()
            ->withoutGlobalScopes()
            ->where('organisation_id', $ticket->organisation_id)
            ->whereIn('title', $postTitles)
            ->get();

        if ($posts->isEmpty()) {
            return;
        }

        $linkerId = $this->linkerIdFor($ticket);

        $ticket->knowledgeBaseArticles()->syncWithoutDetaching(
            $posts->mapWithKeys(fn (Post $post): array => [
                $post->id => [
                    'linked_by' => $linkerId,
                    'organisation_id' => $ticket->organisation_id,
                ],
            ])->all(),
        );
    }

    /**
     * Use the earliest active member of the ticket's organisation, if any.
     */
    private function linkerIdFor(Ticket $ticket): ?int
    {
        $id = User::query()
            ->whereHas(
                'activeOrganisations',
                fn (Builder $query) => $query->where('organisations.id', $ticket->organisation_id)
            )
            ->orderBy('users.id')
            ->value('users.id');

        return $id === null ? null : (int) $id;
    }
}
