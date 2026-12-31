<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\Auditable;
use App\Traits\BelongsToOrganisation;
use Carbon\CarbonImmutable;
use Database\Factories\ContractFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property int|null $organisation_id
 * @property string $contract_number
 * @property string $contractable_type
 * @property int $contractable_id
 * @property string $title
 * @property string|null $description
 * @property int|null $owner_id
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable|null $end_date
 * @property CarbonImmutable|null $renewal_date
 * @property int|null $notice_period_days
 * @property bool $auto_renews
 * @property int|null $renewal_term_months
 * @property string|null $value
 * @property string $currency
 * @property string|null $billing_frequency
 * @property CarbonImmutable|null $signed_at
 * @property CarbonImmutable|null $terminated_at
 * @property string|null $termination_reason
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
 * @property-read Model|null $contractable
 * @property-read User|null $owner
 * @property-read ContractStatus|null $status
 * @property-read Collection<int, Attachment> $attachments
 * @property-read User|null $creator
 * @property-read User|null $updater
 * @property-read User|null $deleter
 * @property-read User|null $restorer
 */
#[Fillable([
    'contractable_type',
    'contractable_id',
    'title',
    'description',
    'owner_id',
    'start_date',
    'end_date',
    'renewal_date',
    'notice_period_days',
    'auto_renews',
    'renewal_term_months',
    'value',
    'currency',
    'billing_frequency',
    'signed_at',
    'status_id',
    'meta',
    'created_by',
    'created_at',
    'updated_by',
    'updated_at',
])]
class Contract extends Model implements Auditable
{
    /**
     * @use HasFactory<ContractFactory>
     */
    use BelongsToOrganisation,
        HasFactory,
        SoftDeletes;

    /**
     * Whether the contract currently holds the given system status key.
     *
     * Uses loadMissing() so it is safe under Model::shouldBeStrict().
     */
    public function isStatus(string $systemKey): bool
    {
        $this->loadMissing('status');

        return $this->status?->system_key === $systemKey;
    }

    /**
     * Get the other party to the contract (a Company or Supplier).
     *
     * @return MorphTo<Model, $this>
     */
    public function contractable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Get the user responsible for the contract.
     *
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * Get the status of the contract.
     *
     * @return BelongsTo<ContractStatus, $this>
     */
    public function status(): BelongsTo
    {
        return $this->belongsTo(ContractStatus::class, 'status_id');
    }

    /**
     * Get the signed copies and other files attached to the contract.
     *
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /**
     * Get the user who created this contract.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated this contract.
     *
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get the user who deleted this contract.
     *
     * @return BelongsTo<User, $this>
     */
    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Get the user who restored this contract.
     *
     * @return BelongsTo<User, $this>
     */
    public function restorer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restored_by');
    }

    /**
     * Get a snapshot of the contract's auditable attributes.
     *
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only([
            'id',
            'contract_number',
            'contractable_type',
            'contractable_id',
            'title',
            'description',
            'owner_id',
            'start_date',
            'end_date',
            'renewal_date',
            'notice_period_days',
            'auto_renews',
            'renewal_term_months',
            'value',
            'currency',
            'billing_frequency',
            'signed_at',
            'terminated_at',
            'termination_reason',
            'status_id',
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
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'renewal_date' => 'immutable_date',
            'notice_period_days' => 'integer',
            'auto_renews' => 'boolean',
            'renewal_term_months' => 'integer',
            'value' => 'decimal:2',
            'signed_at' => 'immutable_date',
            'terminated_at' => 'immutable_datetime',
            'meta' => 'array',
            'restored_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    /**
     * The "booted" method of the model.
     */
    protected static function booted(): void
    {
        static::creating(function (Contract $contract): void {
            if (empty($contract->contract_number)) {
                $contract->contract_number = static::generateContractNumber();
            }
        });
    }

    /**
     * Generate a unique contract number.
     *
     * Checked against the table directly, so soft-deleted rows and other
     * organisations are included, matching the unique index.
     */
    protected static function generateContractNumber(): string
    {
        do {
            $number = 'CON-'.strtoupper(str()->random(8));
        } while (DB::table('contracts')->where('contract_number', $number)->exists());

        return $number;
    }
}
