<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\Auditable;
use App\Traits\BelongsToOrganisation;
use Carbon\CarbonImmutable;
use Database\Factories\SupplierFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property int|null $organisation_id
 * @property string $supplier_number
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $website
 * @property string|null $vat_number
 * @property string|null $registration_number
 * @property string|null $account_reference
 * @property int|null $payment_terms_days
 * @property string|null $currency
 * @property int|null $account_manager_id
 * @property bool $is_active
 * @property string|null $notes
 * @property array<string, mixed>|null $meta
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property int|null $restored_by
 * @property CarbonImmutable|null $restored_at
 * @property CarbonImmutable|null $deleted_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User|null $accountManager
 * @property-read User|null $creator
 * @property-read User|null $updater
 * @property-read User|null $deleter
 * @property-read User|null $restorer
 * @property-read Collection<int, Contact> $contacts
 * @property-read Collection<int, Address> $addresses
 */
#[Fillable([
    'supplier_number',
    'name',
    'email',
    'phone',
    'website',
    'vat_number',
    'registration_number',
    'account_reference',
    'payment_terms_days',
    'currency',
    'account_manager_id',
    'is_active',
    'notes',
    'meta',
    'created_by',
    'created_at',
    'updated_by',
    'updated_at',
])]
class Supplier extends Model implements Auditable
{
    /**
     * @use HasFactory<SupplierFactory>
     */
    use BelongsToOrganisation,
        HasFactory,
        SoftDeletes;

    /**
     * Get the contacts attached to this supplier.
     *
     * @return MorphMany<Contact, $this>
     */
    public function contacts(): MorphMany
    {
        return $this->morphMany(Contact::class, 'contactable');
    }

    /**
     * Get the addresses attached to this supplier.
     *
     * @return MorphMany<Address, $this>
     */
    public function addresses(): MorphMany
    {
        return $this->morphMany(Address::class, 'addressable');
    }

    /**
     * Get the internal account manager.
     *
     * @return BelongsTo<User, $this>
     */
    public function accountManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'account_manager_id');
    }

    /**
     * Get the user who created this supplier.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated this supplier.
     *
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get the user who deleted this supplier.
     *
     * @return BelongsTo<User, $this>
     */
    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Get the user who restored this supplier.
     *
     * @return BelongsTo<User, $this>
     */
    public function restorer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restored_by');
    }

    /**
     * Get a snapshot of the supplier's auditable attributes.
     *
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only([
            'id',
            'supplier_number',
            'name',
            'email',
            'phone',
            'website',
            'vat_number',
            'registration_number',
            'account_reference',
            'payment_terms_days',
            'currency',
            'account_manager_id',
            'is_active',
            'notes',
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
            'payment_terms_days' => 'integer',
            'is_active' => 'boolean',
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
        static::creating(function (Supplier $supplier): void {
            if (empty($supplier->supplier_number)) {
                $supplier->supplier_number = static::generateSupplierNumber();
            }
        });
    }

    /**
     * Generate a unique supplier number.
     *
     * Checked against the table directly, so soft-deleted rows and other
     * organisations are included, matching the unique index.
     */
    protected static function generateSupplierNumber(): string
    {
        do {
            $number = 'SUP-'.strtoupper(str()->random(8));
        } while (DB::table('suppliers')->where('supplier_number', $number)->exists());

        return $number;
    }
}
