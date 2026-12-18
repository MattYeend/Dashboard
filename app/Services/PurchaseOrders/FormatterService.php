<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\CurrencyFormatterService;

class FormatterService
{
    /**
     * Inject the required services into the formatter service.
     */
    public function __construct(
        private readonly CurrencyFormatterService $currencyFormatter,
    ) {}

    /**
     * Shape a purchase order for the frontend. Only allow-listed attributes
     * are returned, never the raw model.
     *
     * @return array<string, mixed>
     */
    public function format(PurchaseOrder $purchaseOrder): array
    {
        $purchaseOrder->loadMissing([
            'supplier',
            'buyer',
            'status',
            'creator',
            'updater',
            'deleter',
            'restorer',
        ]);

        return [
            'id' => $purchaseOrder->id,
            'po_number' => $purchaseOrder->po_number,
            'supplier_id' => $purchaseOrder->supplier_id,
            'title' => $purchaseOrder->title,
            'buyer_id' => $purchaseOrder->buyer_id,
            'description' => $purchaseOrder->description,
            'notes' => $purchaseOrder->notes,
            'terms' => $purchaseOrder->terms,
            'currency' => $purchaseOrder->currency,
            'subtotal' => $purchaseOrder->subtotal,
            'discount_amount' => $purchaseOrder->discount_amount,
            'tax_amount' => $purchaseOrder->tax_amount,
            'total_amount' => $purchaseOrder->total_amount,
            'formatted_total' => $this->currencyFormatter->format(
                (float) $purchaseOrder->total_amount,
                $purchaseOrder->currency,
            ),
            'ordered_at' => $purchaseOrder->ordered_at?->format('Y-m-d'),
            'expected_at' => $purchaseOrder->expected_at?->format('Y-m-d'),
            'sent_at' => $purchaseOrder->sent_at?->format('Y-m-d\TH:i'),
            'received_at' => $purchaseOrder->received_at?->format('Y-m-d\TH:i'),
            'cancelled_at' => $purchaseOrder->cancelled_at?->format('Y-m-d\TH:i'),
            'status_id' => $purchaseOrder->status_id,
            'meta' => $purchaseOrder->meta,
            'created_at' => $purchaseOrder->created_at,
            'updated_at' => $purchaseOrder->updated_at,
            'deleted_at' => $purchaseOrder->deleted_at,
            'restored_at' => $purchaseOrder->restored_at,
            'supplier' => $purchaseOrder->supplier === null ? null : [
                'id' => $purchaseOrder->supplier->id,
                'name' => $purchaseOrder->supplier->name,
            ],
            'buyer' => $this->person($purchaseOrder->buyer),
            'status' => $purchaseOrder->status === null ? null : [
                'id' => $purchaseOrder->status->id,
                'title' => $purchaseOrder->status->title,
                'system_key' => $purchaseOrder->status->system_key,
                'background_colour' => $purchaseOrder->status->background_colour,
                'text_colour' => $purchaseOrder->status->text_colour,
            ],
            'creator' => $this->person($purchaseOrder->creator),
            'updater' => $this->person($purchaseOrder->updater),
            'deleter' => $this->person($purchaseOrder->deleter),
            'restorer' => $this->person($purchaseOrder->restorer),
        ];
    }

    /**
     * Expose only the id and name of a related user.
     *
     * @return array{id: int, name: string}|null
     */
    private function person(?User $user): ?array
    {
        return $user === null
            ? null
            : ['id' => $user->id, 'name' => $user->name];
    }
}
