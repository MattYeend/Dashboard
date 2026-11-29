<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\Auditable;
use App\Traits\BelongsToOrganisation;
use Carbon\CarbonImmutable;
use Database\Factories\ProjectStatusFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * @property int $id
 * @property int|null $organisation_id
 * @property string $title
 * @property string|null $description
 * @property string|null $system_key
 * @property string $background_colour
 * @property string $text_colour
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
    'background_colour',
    'text_colour',
    'meta',
    'created_by',
    'created_at',
    'updated_by',
    'updated_at',
])]
class ProjectStatus extends Model implements Auditable
{
    /**
     * @use HasFactory<ProjectStatusFactory>
     */
    use BelongsToOrganisation,
        HasFactory,
        SoftDeletes;

    public const KEY_PLANNING = 'planning';

    public const KEY_ACTIVE = 'active';

    public const KEY_ON_HOLD = 'on_hold';

    public const KEY_COMPLETED = 'completed';

    public const KEY_CANCELLED = 'cancelled';

    /**
     * The keys the Projects and Milestones workflow depends on. Statuses
     * carrying one of these keys cannot be deleted or renamed.
     *
     * @var array<int, string>
     */
    public const SYSTEM_KEYS = [
        self::KEY_PLANNING,
        self::KEY_ACTIVE,
        self::KEY_ON_HOLD,
        self::KEY_COMPLETED,
        self::KEY_CANCELLED,
    ];

    /**
     * Resolve the ID of a system status for the current organisation.
     *
     * The BelongsToOrganisation global scope limits the lookup to the
     * current tenant. A missing row means the seeder has not been run,
     * which is a configuration fault, so it fails loudly.
     *
     * @throws RuntimeException
     */
    public static function idForKey(string $key): int
    {
        $id = static::query()->where('system_key', $key)->value('id');

        if ($id === null) {
            throw new RuntimeException("Project status '{$key}' is missing. Run ProjectStatusSeeder.");
        }

        return (int) $id;
    }

    /**
     * Whether this status is a protected system status.
     */
    public function isSystem(): bool
    {
        return $this->system_key !== null;
    }

    /**
     * Get the user who created this project status.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated this project status.
     *
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get the user who deleted this project status.
     *
     * @return BelongsTo<User, $this>
     */
    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Get the user who restored this project status.
     *
     * @return BelongsTo<User, $this>
     */
    public function restorer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restored_by');
    }

    /**
     * Get a snapshot of the project status's auditable attributes.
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
            'system_key',
            'background_colour',
            'text_colour',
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
            'restored_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }
}
