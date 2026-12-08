<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToOrganisation;
use Database\Factories\PostTicketFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'organisation_id', 
    'post_id', 
    'ticket_id', 
    'linked_by'
])]
class PostTicket extends Model
{
    /** 
     * @use HasFactory<PostTicketFactory> 
     */
    use BelongsToOrganisation, 
        HasFactory;

    protected $table = 'post_ticket';

    /**
     * Get the linked article.
     *
     * @return BelongsTo<Post, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    /**
     * Get the ticket the article is attached to.
     *
     * @return BelongsTo<Ticket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /**
     * Get the user who linked the article.
     *
     * @return BelongsTo<User, $this>
     */
    public function linker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'linked_by');
    }
}