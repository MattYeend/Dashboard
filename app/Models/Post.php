<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\Auditable;
use App\Contracts\HasLikes;
use App\Traits\BelongsToOrganisation;
use App\Traits\Commentable;
use App\Traits\Likeable;
use Carbon\CarbonImmutable;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $organisation_id
 * @property string $title
 * @property string $description
 * @property string|null $image
 * @property string $visibility
 * @property bool $is_faq
 * @property string|null $slug
 * @property CarbonImmutable|null $published_at
 * @property int $helpful_count
 * @property int $unhelpful_count
 * @property array<string, mixed>|null $meta
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property int|null $restored_by
 * @property CarbonImmutable|null $restored_at
 * @property CarbonImmutable|null $deleted_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User|null $creator
 * @property-read User|null $updater
 * @property-read User|null $deleter
 * @property-read User|null $restorer
 */
#[Fillable([
    'title',
    'description',
    'image',
    'is_faq',
    'meta',
    'created_by',
    'updated_by',
])]
class Post extends Model implements Auditable, HasLikes
{
    /**
     * @use HasFactory<PostFactory>
     */
    use BelongsToOrganisation,
        Commentable,
        HasFactory,
        Likeable,
        SoftDeletes;

    public const VISIBILITY_PUBLIC = 'public';

    public const VISIBILITY_INTERNAL = 'internal';

    /**
     * Get the categories associated with this post.
     *
     * @return BelongsToMany<Category, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'category_post');
    }

    /**
     * Get the tags associated with this post.
     *
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    /**
     * Get the tickets this article has been attached to.
     *
     * @return BelongsToMany<Ticket, $this>
     */
    public function tickets(): BelongsToMany
    {
        return $this->belongsToMany(Ticket::class, 'post_ticket')
            ->withPivot(['linked_by', 'organisation_id'])
            ->withTimestamps();
    }

    /**
     * Scope to articles safe to show on the public help centre.
     *
     * The article must be public, already published, in at least one
     * category, and in no internal category.
     *
     * @param  Builder<Post>  $query
     * @return Builder<Post>
     */
    public function scopePublicVisible(Builder $query): Builder
    {
        return $query->where('visibility', self::VISIBILITY_PUBLIC)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->whereHas('categories')
            ->whereDoesntHave(
                'categories',
                fn (Builder $q) => $q->where('visibility', '!=', Category::VISIBILITY_PUBLIC)
            );
    }

    /**
     * Get the user who created this post.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated this post.
     *
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get the user who deleted this post.
     *
     * @return BelongsTo<User, $this>
     */
    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Get the user who restored this post.
     *
     * @return BelongsTo<User, $this>
     */
    public function restorer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restored_by');
    }

    /**
     * Get a snapshot of the post's auditable attributes.
     *
     * Used by the audit log to capture before/after state on create,
     * update, delete and restore actions.
     *
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only([
            'id',
            'title',
            'description',
            'image',
            'visibility',
            'slug',
            'is_faq',
            'published_at',
            'meta',
        ]);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'deleted_at' => 'immutable_datetime',
            'restored_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'is_faq' => 'boolean',
        ];
    }
}
