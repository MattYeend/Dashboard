<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\OrganisationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Laravel\Cashier\Billable;
use Spatie\Multitenancy\Models\Tenant;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property bool $help_centre_noindex
 * @property array|null $meta
 * @property array|null $settings
 * @property CarbonImmutable|null $deleted_at
 * @property CarbonImmutable|null $restored_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property string|null $stripe_id
 * @property string|null $pm_type
 * @property string|null $pm_last_four
 * @property Carbon|null $trial_ends_at
 * @property-read User|null $creator
 * @property-read User|null $updater
 * @property-read User|null $deleter
 * @property-read User|null $restorer
 */
#[Fillable([
    'name',
    'slug',
    'meta',
    'settings',
    'created_by',
    'created_at',
    'updated_by',
    'updated_at',
])]
class Organisation extends Tenant implements Auditable
{
    /**
     * @use HasFactory<OrganisationFactory>
     */
    use Billable,
        HasFactory,
        SoftDeletes;

    /**
     * Get the users who are members of this organisation.
     *
     * @return BelongsToMany<User, $this, OrganisationMembership>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(OrganisationMembership::class)
            ->withPivot([
                'id',
                'status',
                'role',
                'invited_role',
                'invitation_token',
                'invited_at',
                'joined_at',
                'invited_by',
                'created_by',
                'updated_by',
            ])
            ->withTimestamps();
    }

    /**
     * Get only the users with an active membership.
     *
     * @return BelongsToMany<User, $this, OrganisationMembership>
     */
    public function activeUsers(): BelongsToMany
    {
        return $this->users()->where('organisation_user.status', OrganisationMembership::STATUS_ACTIVE);
    }

    /**
     * Determine whether the given user holds an owner or admin role
     * within this organisation - the in-organisation management tier,
     * distinct from the app-wide Spatie Admin/Super Admin roles.
     */
    public function hasManagementRoleFor(User $user): bool
    {
        return $this->activeUsers()
            ->where('organisation_user.user_id', $user->id)
            ->whereIn('organisation_user.role', ['owner', 'admin'])
            ->exists();
    }

    /**
     * Determine whether the given user holds the owner role within this
     * organisation, i.e. the single highest in-organisation tier, distinct
     * from the owner-or-admin management tier above.
     */
    public function hasOwnerRoleFor(User $user): bool
    {
        return $this->activeUsers()
            ->whereKey($user->id)
            ->where('organisation_user.role', 'owner')
            ->exists();
    }

    /**
     * Determine whether the given user holds an owner or admin role
     * within this organisation, and can therefore manage billing.
     */
    public function hasBillingRoleFor(User $user): bool
    {
        return $this->hasManagementRoleFor($user);
    }

    /**
     * Add a user as an active member of the organisation immediately,
     * bypassing the invitation flow. Used when membership is granted
     * directly rather than via InvitationService::accept() - e.g. the
     * organisation's creator, or test/seeder setup.
     */
    public function addActiveMember(int $userId, ?int $createdBy = null): void
    {
        $this->users()->syncWithoutDetaching([
            $userId => [
                'status' => OrganisationMembership::STATUS_ACTIVE,
                'joined_at' => now(),
                'created_by' => $createdBy ?? $userId,
            ],
        ]);
    }

    /**
     * Get the attachment currently set as this organisation's logo, if any.
     *
     * Scoped to this organisation's own attachments on both the
     * organisation_id column and the polymorphic attachable columns, and
     * excludes soft-deleted rows - a stale or removed logo reference in
     * settings should never resolve to a file.
     */
    public function logoAttachment(): ?Attachment
    {
        $attachmentId = $this->settings['logo_attachment_id'] ?? null;

        if (! $attachmentId) {
            return null;
        }

        return Attachment::query()
            ->where('organisation_id', $this->id)
            ->where('attachable_type', self::class)
            ->where('attachable_id', $this->id)
            ->find($attachmentId);
    }

    /**
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, $this->getForeignKey())
            ->orderBy('created_at', 'desc');
    }

    /**
     * Get the user who created this organisation.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated this organisation.
     *
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get the user who deleted this organisation.
     *
     * @return BelongsTo<User, $this>
     */
    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Get the user who restored this organisation.
     *
     * @return BelongsTo<User, $this>
     */
    public function restorer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restored_by');
    }

    /**
     * Get a snapshot of the organisation's auditable attributes.
     *
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only([
            'id',
            'name',
            'slug',
            'meta',
            'settings',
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
            'settings' => 'array',
            'deleted_at' => 'immutable_datetime',
            'restored_at' => 'immutable_datetime',
            'help_centre_noindex' => 'boolean',
        ];
    }
}
