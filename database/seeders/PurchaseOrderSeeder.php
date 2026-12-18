<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderStatus;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\Concerns\ResolvesDefaultOrganisation;
use Illuminate\Database\Seeder;

/**
 * Seeds one draft purchase order for each seeded supplier. No Faker data.
 *
 * The orders are headers only. The order lines, and with them the totals,
 * arrive with PurchaseOrderItemSeeder. Safe to run repeatedly: rows are keyed
 * on po_number, including soft-deleted rows.
 */
class PurchaseOrderSeeder extends Seeder
{
    use ResolvesDefaultOrganisation;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->defaultOrganisation();

        $draftId = PurchaseOrderStatus::idForKey(PurchaseOrderStatus::KEY_DRAFT);

        $buyerId = User::query()
            ->where('email', 'manager@example.com')
            ->value('id');

        foreach ($this->getPurchaseOrders() as $row) {
            $supplier = Supplier::query()
                ->where('account_reference', $row['supplier_reference'])
                ->first();

            if ($supplier === null) {
                $this->command?->warn("Supplier {$row['supplier_reference']} not found, run SupplierSeeder first...");

                continue;
            }

            unset($row['supplier_reference']);

            PurchaseOrder::withTrashed()->firstOrCreate(
                ['po_number' => $row['po_number']],
                [
                    ...$row,
                    'supplier_id' => $supplier->id,
                    'buyer_id' => $buyerId,
                    'status_id' => $draftId,
                    'currency' => $supplier->currency ?? config('currencies.default'),
                    'ordered_at' => now()->toDateString(),
                    'expected_at' => now()->addDays(14)->toDateString(),
                ]
            );
        }
    }

    /**
     * Get the predefined purchase order headers to seed.
     *
     * @return array<int, array<string, string>>
     */
    private function getPurchaseOrders(): array
    {
        return [
            [
                'po_number' => 'PO-100001',
                'supplier_reference' => 'NOS-001',
                'title' => 'Quarterly stationery and print consumables restock',
                'description' => 'Paper, toner and general stationery for the next quarter.',
                'notes' => 'Deliver to the main office reception.',
                'terms' => 'Payment due within 30 days of invoice.',
            ],
            [
                'po_number' => 'PO-100002',
                'supplier_reference' => 'MIT-002',
                'title' => 'Replacement keyboards, mice and docking stations',
                'description' => 'Peripherals to replace worn equipment across the team.',
                'notes' => 'Partial delivery is acceptable.',
                'terms' => 'Payment due within 14 days of invoice.',
            ],
        ];
    }
}
