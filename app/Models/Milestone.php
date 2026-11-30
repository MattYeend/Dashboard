<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\Auditable;
use App\Traits\BelongsToOrganisation;
use Carbon\CarbonImmutable;
use Database\Factories\MilestoneFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $organisation_id
 * @property int $project_id
 * @property string $title
 * @property string|null $description
 * @property CarbonImmutable $due_date
 * @property CarbonImmutable|null $completed_at
 * @property int|null $position
 * @property array<string, mixed>|null $meta
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property int|null $restored_by
 * @property CarbonImmutable|null $restored_at
 * @property CarbonImmutable|null $deleted_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Project|null $project
 * @property-read User|null $creator
 * @property-read User|null $updater
 * @property-read User|null $deleter
 * @property-read User|null $restorer
 */
#[Fillable([
    'title',
    'description',
    'due_date',
    'position',
    'meta',
    'created_by',
    'created_at',
    'updated_by',
    'updated_at',
])]
class Milestone extends Model implements Auditable
{
    /**
     * @use HasFactory<MilestoneFactory>
     */
    use BelongsToOrganisation,
        HasFactory,
        SoftDeletes;

    public const STATE_COMPLETED = 'completed';

    public const STATE_OVERDUE = 'overdue';

    public const STATE_UPCOMING = 'upcoming';

    /**
     * The derived states a milestone can be in.
     *
     * @var array<int, string>
     */
    public const STATES = [
        self::STATE_COMPLETED,
        self::STATE_OVERDUE,
        self::STATE_UPCOMING,
    ];

    /**
     * Whether the milestone has been completed.
     */
    public function isCompleted(): bool
    {
        return $this->completed_at !== null;
    }

    /**
     * The state derived from completed_at and due_date.
     *
     * A milestone due today is still upcoming.
     */
    public function state(): string
    {
        if ($this->isCompleted()) {
            return self::STATE_COMPLETED;
        }

        return $this->due_date->lt(now()->startOfDay())
            ? self::STATE_OVERDUE
            : self::STATE_UPCOMING;
    }

    /**
     * Get the project.
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    /**
     * Get the user who created this milestone.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated this milestone.
     *
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get the user who deleted this milestone.
     *
     * @return BelongsTo<User, $this>
     */
    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Get the user who restored this milestone.
     *
     * @return BelongsTo<User, $this>
     */
    public function restorer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restored_by');
    }

    /**
     * Get a snapshot of the milestone's auditable attributes.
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
            'project_id',
            'title',
            'description',
            'due_date',
            'completed_at',
            'position',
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
            'due_date' => 'immutable_date',
            'completed_at' => 'immutable_datetime',
            'position' => 'integer',
            'meta' => 'array',
            'restored_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }
}
