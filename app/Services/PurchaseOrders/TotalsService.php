<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class TotalsService
{
    /**
     * Recalculate every line and the order totals from the stored lines.
     *
     * Totals are only ever written here, from server side data, so a client can
     * never post a total. A header discount larger than the subtotal is clamped
     * to the subtotal, so the order total can never go below the tax amount.
     */
    public function recalculate(PurchaseOrder $order): PurchaseOrder
    {
        return DB::transaction(function () use ($order): PurchaseOrder {
            // Lock the order row so two simultaneous line changes cannot interleave.
            PurchaseOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $order->refresh();

            $subtotal = '0.00';
            $tax = '0.00';

            foreach ($order->purchaseOrderItems()->get() as $item) {
                $lineTotal = $this->lineTotal($item->quantity, $item->unit_price, 0);
                $lineTax = $this->lineTax($lineTotal, $item->tax_rate);

                $item->forceFill([
                    'line_total' => $lineTotal,
                    'line_tax' => $lineTax,
                ])->saveQuietly();

                $subtotal = bcadd($subtotal, $lineTotal, 2);
                $tax = bcadd($tax, $lineTax, 2);
            }

            $discount = $this->normalise($order->discount_amount);

            if (bccomp($discount, $subtotal, 2) === 1) {
                $discount = $subtotal;
            }

            $order->forceFill([
                'subtotal' => $subtotal,
                'tax_amount' => $tax,
                'total_amount' => bcadd(bcsub($subtotal, $discount, 2), $tax, 2),
            ])->save();

            return $order;
        });
    }

    /**
     * Recalculate the order that owns the given line.
     */
    public function recalculateForItem(PurchaseOrderItem $item): PurchaseOrder
    {
        return $this->recalculate(
            PurchaseOrder::query()->findOrFail($item->purchase_order_id)
        );
    }

    /**
     * Normalise a money value to a two-decimal string.
     *
     * @throws InvalidArgumentException
     */
    public function normalise(mixed $value): string
    {
        $value = trim((string) ($value ?? ''));

        if ($value === '') {
            return '0.00';
        }

        if (! preg_match('/^\d+(\.\d+)?$/', $value)) {
            throw new InvalidArgumentException('Money values must be non-negative decimal strings.');
        }

        return bcadd($value, '0', 2);
    }

    /**
     * Apply a header discount and tax to a subtotal.
     *
     * @return array{subtotal: string, discount_amount: string, tax_amount: string, total_amount: string}
     *
     * @throws InvalidArgumentException when the discount exceeds the subtotal
     */
    public function applyDiscount(mixed $subtotal, mixed $discount, mixed $tax): array
    {
        $subtotal = $this->normalise($subtotal);
        $discount = $this->normalise($discount);
        $tax = $this->normalise($tax);

        if (bccomp($discount, $subtotal, 2) === 1) {
            throw new InvalidArgumentException('The discount cannot exceed the subtotal.');
        }

        $net = bcsub($subtotal, $discount, 2);

        return [
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'tax_amount' => $tax,
            'total_amount' => bcadd($net, $tax, 2),
        ];
    }

    /**
     * Calculate a line total: quantity x unit price, less the line discount.
     *
     * All steps use bcmath on strings. The product of a 2dp quantity and a
     * 2dp price is exact at 4dp, so nothing is rounded until the very end,
     * and the final step rounds half up to 2dp.
     */
    public function lineTotal(mixed $quantity, mixed $unitPrice, mixed $discountPercent): string
    {
        $gross = bcmul($this->normalise($quantity), $this->normalise($unitPrice), 4);
        $factor = bcsub('100', $this->normalise($discountPercent), 2);

        return $this->roundHalfUp(bcdiv(bcmul($gross, $factor, 6), '100', 8));
    }

    /**
     * Calculate the tax on a line from its (already rounded) line total.
     */
    public function lineTax(mixed $lineTotal, mixed $taxRate): string
    {
        return $this->roundHalfUp(
            bcdiv(bcmul($this->normalise($lineTotal), $this->normalise($taxRate), 4), '100', 8)
        );
    }

    /**
     * Round a non-negative bcmath value half up to two decimal places.
     */
    private function roundHalfUp(string $value): string
    {
        return bcadd($value, '0.005', 2);
    }
}
