<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Organisation;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Services\PurchaseOrderItems\DataPreparationService;
use Database\Seeders\Concerns\ResolvesDefaultOrganisation;
use Illuminate\Database\Seeder;

class PurchaseOrderItemSeeder extends Seeder
{
    use ResolvesDefaultOrganisation;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->seedForOrganisation($this->defaultOrganisation());
    }

    /**
     * Seed the sample purchase order items for the given organisation.
     */
    public function seedForOrganisation(Organisation $organisation): void
    {
        $purchaseOrderIds = PurchaseOrder::withoutGlobalScope('organisation')
            ->where('organisation_id', $organisation->id)
            ->orderBy('id')
            ->limit(2)
            ->pluck('id')
            ->values();

        if ($purchaseOrderIds->isEmpty()) {
            $this->command?->warn('No purchase orders found, skipping purchase order item seeding...');

            return;
        }

        $calculator = new DataPreparationService;

        foreach ($this->rows() as $row) {
            $purchaseOrderId = $purchaseOrderIds->get($row['purchase_order']);

            if ($purchaseOrderId === null) {
                continue;
            }

            $exists = PurchaseOrderItem::withoutGlobalScope('organisation')
                ->withTrashed()
                ->where('organisation_id', $organisation->id)
                ->where('purchase_order_id', $purchaseOrderId)
                ->where('name', $row['name'])
                ->exists();

            if ($exists) {
                continue;
            }

            $totals = $calculator->calculateTotals($row['quantity'], $row['unit_price'], $row['tax_rate']);

            $item = new PurchaseOrderItem([
                'position' => $row['position'],
                'name' => $row['name'],
                'description' => $row['description'],
                'unit' => $row['unit'],
                'quantity' => $row['quantity'],
                'unit_price' => $row['unit_price'],
                'tax_rate' => $row['tax_rate'],
            ]);

            $item->forceFill([
                'organisation_id' => $organisation->id,
                'purchase_order_id' => $purchaseOrderId,
                'quantity_received' => $row['quantity_received'],
                'line_total' => $totals['line_total'],
                'line_tax' => $totals['line_tax'],
            ])->save();
        }
    }

    /**
     * The lines to seed. purchase_order is the position of the purchase order in
     * the list of the first two purchase orders by id. quantity_received never
     * exceeds quantity.
     *
     * @return array<int, array<string, mixed>>
     */
    private function rows(): array
    {
        return [
            [
                'purchase_order' => 0,
                'position' => 1,
                'name' => 'A4 copier paper, 80gsm',
                'description' => 'Box of 5 reams, white.',
                'unit' => 'box',
                'quantity' => 20,
                'unit_price' => 18.50,
                'tax_rate' => 20,
                'quantity_received' => 12,
            ],
            [
                'purchase_order' => 0,
                'position' => 2,
                'name' => 'Black toner cartridge',
                'description' => 'High yield cartridge for the first floor printer.',
                'unit' => 'each',
                'quantity' => 4,
                'unit_price' => 62.00,
                'tax_rate' => 20,
                'quantity_received' => 0,
            ],
            [
                'purchase_order' => 0,
                'position' => 3,
                'name' => 'Lever arch file, A4',
                'description' => 'Blue, 70mm spine.',
                'unit' => 'each',
                'quantity' => 50,
                'unit_price' => 2.35,
                'tax_rate' => 20,
                'quantity_received' => 50,
            ],
            [
                'purchase_order' => 1,
                'position' => 1,
                'name' => 'Ethernet patch cable, 2m',
                'description' => 'Cat6, snagless boot, grey.',
                'unit' => 'each',
                'quantity' => 40,
                'unit_price' => 1.80,
                'tax_rate' => 20,
                'quantity_received' => 0,
            ],
            [
                'purchase_order' => 1,
                'position' => 2,
                'name' => '24 port managed network switch',
                'description' => 'Gigabit, rack mountable.',
                'unit' => 'each',
                'quantity' => 2,
                'unit_price' => 189.00,
                'tax_rate' => 20,
                'quantity_received' => 1,
            ],
            [
                'purchase_order' => 1,
                'position' => 3,
                'name' => 'Cable ties, 200mm',
                'description' => 'Pack of 100, black.',
                'unit' => 'pack',
                'quantity' => 10,
                'unit_price' => 3.20,
                'tax_rate' => 20,
                'quantity_received' => 0,
            ],
        ];
    }
}
