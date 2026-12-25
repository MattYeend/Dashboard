<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\Auditable;
use App\Traits\BelongsToOrganisation;
use Carbon\CarbonImmutable;
use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property string $reference
 * @property int|null $user_id
 * @property string $description
 * @property string $category
 * @property int|null $supplier_id
 * @property int|null $purchase_order_id
 * @property CarbonImmutable $incurred_on
 * @property string $amount
 * @property string|null $tax_amount
 * @property string|null $total_amount
 * @property string|null $currency
 * @property string|null $payment_method
 * @property bool $is_reimbursable
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $approved_at
 * @property int|null $approved_by
 * @property CarbonImmutable|null $rejected_at
 * @property string|null $rejection_reason
 * @property CarbonImmutable|null $reimbursed_at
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
 * @property-read User|null $claimant
 * @property-read Supplier|null $supplier
 * @property-read PurchaseOrder|null $purchaseOrder
 * @property-read ExpenseStatus|null $status
 * @property-read User|null $approver
 * @property-read User|null $creator
 * @property-read User|null $updater
 * @property-read User|null $deleter
 * @property-read User|null $restorer
 */
#[Fillable([
    'reference',
    'description',
    'category',
    'supplier_id',
    'purchase_order_id',
    'incurred_on',
    'amount',
    'tax_amount',
    'currency',
    'payment_method',
    'is_reimbursable',
    'meta',
    'created_by',
    'created_at',
    'updated_by',
    'updated_at',
])]
class Expense extends Model implements Auditable
{
    /**
     * @use HasFactory<ExpenseFactory>
     */
    use BelongsToOrganisation,
        HasFactory,
        SoftDeletes;

    /**
     * Whether the expense currently holds the given system status key.
     *
     * Uses loadMissing() so it is safe under Model::shouldBeStrict().
     */
    public function isStatus(string $systemKey): bool
    {
        $this->loadMissing('status');

        return $this->status?->system_key === $systemKey;
    }

    /**
     * Get the claimant.
     *
     * @return BelongsTo<User, $this>
     */
    public function claimant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get the supplier.
     *
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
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
     * Get the status assigned to this expense.
     *
     * @return BelongsTo<ExpenseStatus, $this>
     */
    public function status(): BelongsTo
    {
        return $this->belongsTo(ExpenseStatus::class, 'status_id');
    }

    /**
     * Get the receipts attached to this expense.
     *
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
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
     * Get the user who created this expense.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated this expense.
     *
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get the user who deleted this expense.
     *
     * @return BelongsTo<User, $this>
     */
    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Get the user who restored this expense.
     *
     * @return BelongsTo<User, $this>
     */
    public function restorer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restored_by');
    }

    /**
     * Get a snapshot of the expense's auditable attributes.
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
            'reference',
            'user_id',
            'description',
            'category',
            'supplier_id',
            'purchase_order_id',
            'incurred_on',
            'amount',
            'tax_amount',
            'total_amount',
            'currency',
            'payment_method',
            'is_reimbursable',
            'submitted_at',
            'approved_at',
            'approved_by',
            'rejected_at',
            'rejection_reason',
            'reimbursed_at',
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
            'incurred_on' => 'immutable_date',
            'amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'is_reimbursable' => 'boolean',
            'submitted_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
            'rejected_at' => 'immutable_datetime',
            'reimbursed_at' => 'immutable_datetime',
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
        static::creating(function (Expense $expense): void {
            if (empty($expense->reference)) {
                $expense->reference = static::generateNumber();
            }
        });
    }

    /**
     * Generate a unique expense reference.
     *
     * Checked against the table directly so soft-deleted rows are included.
     */
    protected static function generateNumber(): string
    {
        do {
            $number = 'EXP-'.strtoupper(str()->random(8));
        } while (DB::table('expenses')->where('reference', $number)->exists());

        return $number;
    }
}
