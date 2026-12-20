<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\Auditable;
use App\Traits\BelongsToOrganisation;
use Carbon\CarbonImmutable;
use Database\Factories\PurchaseOrderItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $organisation_id
 * @property int $purchase_order_id
 * @property int|null $product_id
 * @property int|null $position
 * @property string $name
 * @property string|null $description
 * @property string|null $unit
 * @property string $quantity
 * @property string $unit_price
 * @property string|null $tax_rate
 * @property string|null $quantity_received
 * @property string|null $line_total
 * @property string|null $line_tax
 * @property array<string, mixed>|null $meta
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property int|null $restored_by
 * @property CarbonImmutable|null $restored_at
 * @property CarbonImmutable|null $deleted_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read PurchaseOrder|null $purchaseOrder
 * @property-read Product|null $product
 * @property-read User|null $creator
 * @property-read User|null $updater
 * @property-read User|null $deleter
 * @property-read User|null $restorer
 */
#[Fillable([
    'product_id',
    'position',
    'name',
    'description',
    'unit',
    'quantity',
    'unit_price',
    'tax_rate',
    'meta',
    'created_by',
    'created_at',
    'updated_by',
    'updated_at',
])]
class PurchaseOrderItem extends Model implements Auditable
{
    /**
     * @use HasFactory<PurchaseOrderItemFactory>
     */
    use BelongsToOrganisation,
        HasFactory,
        SoftDeletes;

    /**
     * The quantity still to be received, never below zero.
     */
    public function quantityOutstanding(): string
    {
        $outstanding = (float) $this->quantity - (float) ($this->quantity_received ?? 0);

        return number_format(max($outstanding, 0), 2, '.', '');
    }

    /**
     * Get the purchase order.
     *
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    /**
     * Get the product.
     *
     * Soft-deleted products are included so a line keeps its label.
     *
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id')->withTrashed();
    }

    /**
     * Get the user who created this purchase order item.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated this purchase order item.
     *
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get the user who deleted this purchase order item.
     *
     * @return BelongsTo<User, $this>
     */
    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Get the user who restored this purchase order item.
     *
     * @return BelongsTo<User, $this>
     */
    public function restorer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restored_by');
    }

    /**
     * Get a snapshot of the purchase order item's auditable attributes.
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
            'purchase_order_id',
            'product_id',
            'position',
            'name',
            'description',
            'unit',
            'quantity',
            'unit_price',
            'tax_rate',
            'quantity_received',
            'line_total',
            'line_tax',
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
            'position' => 'integer',
            'quantity' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'quantity_received' => 'decimal:2',
            'line_total' => 'decimal:2',
            'line_tax' => 'decimal:2',
            'meta' => 'array',
            'restored_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }
}
