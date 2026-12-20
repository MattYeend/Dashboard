<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\Auditable;
use App\Traits\BelongsToOrganisation;
use Carbon\CarbonImmutable;
use Database\Factories\PurchaseOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property string $po_number
 * @property int|null $supplier_id
 * @property string $title
 * @property int|null $buyer_id
 * @property string|null $description
 * @property string|null $notes
 * @property string|null $terms
 * @property string $currency
 * @property string $subtotal
 * @property string $discount_amount
 * @property string $tax_amount
 * @property string $total_amount
 * @property CarbonImmutable|null $ordered_at
 * @property CarbonImmutable|null $expected_at
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $received_at
 * @property CarbonImmutable|null $cancelled_at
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
 * @property-read Supplier|null $supplier
 * @property-read User|null $buyer
 * @property-read PurchaseOrderStatus|null $status
 * @property-read Collection<int, PurchaseOrderItem> $purchaseOrderItems
 * @property-read User|null $creator
 * @property-read User|null $updater
 * @property-read User|null $deleter
 * @property-read User|null $restorer
 */
#[Fillable([
    'po_number',
    'supplier_id',
    'title',
    'buyer_id',
    'description',
    'notes',
    'terms',
    'currency',
    'subtotal',
    'discount_amount',
    'tax_amount',
    'total_amount',
    'ordered_at',
    'expected_at',
    'status_id',
    'meta',
    'created_by',
    'created_at',
    'updated_by',
    'updated_at',
])]
class PurchaseOrder extends Model implements Auditable
{
    /**
     * @use HasFactory<PurchaseOrderFactory>
     */
    use BelongsToOrganisation,
        HasFactory,
        SoftDeletes;

    /**
     * Get the supplier the order was placed with.
     *
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    /**
     * Get the buyer responsible for the order.
     *
     * @return BelongsTo<User, $this>
     */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    /**
     * Get the status assigned to this purchase order.
     *
     * @return BelongsTo<PurchaseOrderStatus, $this>
     */
    public function status(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderStatus::class, 'status_id');
    }

    /**
     * Get the lines on this purchase order.
     *
     * @return HasMany<PurchaseOrderItem, $this>
     */
    public function purchaseOrderItems(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class, 'purchase_order_id');
    }

    /**
     * Get the user who created this purchase order.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated this purchase order.
     *
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get the user who deleted this purchase order.
     *
     * @return BelongsTo<User, $this>
     */
    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Get the user who restored this purchase order.
     *
     * @return BelongsTo<User, $this>
     */
    public function restorer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restored_by');
    }

    /**
     * Whether the purchase order currently holds the given system status key.
     *
     * Uses loadMissing() so it is safe under Model::shouldBeStrict().
     */
    public function isStatus(string $systemKey): bool
    {
        $this->loadMissing('status');

        return $this->status?->system_key === $systemKey;
    }

    /**
     * Get a snapshot of the purchase order's auditable attributes.
     *
     * Used by the audit log to capture before and after state on create,
     * update, delete and restore actions.
     *
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only([
            'id',
            'po_number',
            'supplier_id',
            'title',
            'buyer_id',
            'description',
            'notes',
            'terms',
            'currency',
            'subtotal',
            'discount_amount',
            'tax_amount',
            'total_amount',
            'ordered_at',
            'expected_at',
            'sent_at',
            'received_at',
            'cancelled_at',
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
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'ordered_at' => 'immutable_date',
            'expected_at' => 'immutable_date',
            'sent_at' => 'immutable_datetime',
            'received_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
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
        static::creating(function (PurchaseOrder $purchaseOrder): void {
            if (empty($purchaseOrder->po_number)) {
                $purchaseOrder->po_number = static::generateNumber();
            }
        });
    }

    /**
     * Generate a unique purchase order number.
     *
     * Checked against the table directly, so soft-deleted rows and other
     * organisations are included, matching the unique index.
     */
    protected static function generateNumber(): string
    {
        do {
            $number = 'PO-'.strtoupper(str()->random(8));
        } while (DB::table('purchase_orders')->where('po_number', $number)->exists());

        return $number;
    }
}
