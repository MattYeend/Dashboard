<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\Auditable;
use App\Traits\BelongsToOrganisation;
use Carbon\CarbonImmutable;
use Database\Factories\TimesheetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $organisation_id
 * @property int|null $user_id
 * @property CarbonImmutable $week_start
 * @property int|null $total_minutes
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $approved_at
 * @property int|null $approved_by
 * @property CarbonImmutable|null $rejected_at
 * @property string|null $rejection_reason
 * @property int|null $status_id
 * @property array<string, mixed>|null $meta
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property int|null $restored_by
 * @property CarbonImmutable|null $restored_at
 * @property CarbonImmutable|null $deleted_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User|null $user
 * @property-read User|null $approver
 * @property-read TimesheetStatus|null $status
 * @property-read Collection<int, TimeEntry> $entries
 * @property-read User|null $creator
 * @property-read User|null $updater
 * @property-read User|null $deleter
 * @property-read User|null $restorer
 */
#[Fillable([
    'week_start',
    'meta',
    'created_by',
    'created_at',
    'updated_by',
    'updated_at',
])]
class Timesheet extends Model implements Auditable
{
    /**
     * @use HasFactory<TimesheetFactory>
     */
    use BelongsToOrganisation,
        HasFactory,
        SoftDeletes;

    /**
     * Whether the timesheet currently holds the given system status key.
     *
     * Uses loadMissing() so it is safe under Model::shouldBeStrict().
     */
    public function isStatus(string $systemKey): bool
    {
        $this->loadMissing('status');

        return $this->status?->system_key === $systemKey;
    }

    /**
     * The last day (Sunday) of the timesheet's week.
     */
    public function weekEnd(): CarbonImmutable
    {
        return $this->week_start->addDays(6);
    }

    /**
     * Get the status of this timesheet.
     *
     * Soft-deleted statuses are included so a timesheet keeps its label.
     *
     * @return BelongsTo<TimesheetStatus, $this>
     */
    public function status(): BelongsTo
    {
        return $this->belongsTo(TimesheetStatus::class, 'status_id')->withTrashed();
    }

    /**
     * Get the timesheet owner.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get the time entries that make up this timesheet.
     *
     * @return HasMany<TimeEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(TimeEntry::class, 'timesheet_id');
    }

    /**
     * Get the approving user.
     *
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Get the user who created this timesheet.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated this timesheet.
     *
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get the user who deleted this timesheet.
     *
     * @return BelongsTo<User, $this>
     */
    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Get the user who restored this timesheet.
     *
     * @return BelongsTo<User, $this>
     */
    public function restorer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restored_by');
    }

    /**
     * Get a snapshot of the timesheet's auditable attributes.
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
            'user_id',
            'week_start',
            'total_minutes',
            'submitted_at',
            'approved_at',
            'approved_by',
            'rejected_at',
            'rejection_reason',
            'status_id',
            'meta',
        ]);
    }

    /**
     * Store the week start as a plain date so exact date comparisons match on every database.
     *
     * @return Attribute<CarbonImmutable|null, mixed>
     */
    protected function weekStart(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value): ?CarbonImmutable => CarbonImmutable::make($value)?->startOfDay(),
            set: fn (mixed $value): ?string => CarbonImmutable::make($value)?->toDateString(),
        );
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'total_minutes' => 'integer',
            'submitted_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
            'rejected_at' => 'immutable_datetime',
            'meta' => 'array',
            'restored_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }
}
