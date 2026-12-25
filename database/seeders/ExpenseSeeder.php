<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Expense;
use App\Models\ExpenseStatus;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\Concerns\ResolvesDefaultOrganisation;
use Illuminate\Database\Seeder;

/**
 * Seeds real draft expenses for the default organisation. No Faker data.
 * Safe to run repeatedly: rows are keyed on reference, including soft-deleted
 * rows.
 */
class ExpenseSeeder extends Seeder
{
    use ResolvesDefaultOrganisation;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->defaultOrganisation();

        $draftId = ExpenseStatus::idForKey(ExpenseStatus::KEY_DRAFT);

        foreach ($this->getExpenses() as $row) {
            if (Expense::withTrashed()->where('reference', $row['reference'])->exists()) {
                continue;
            }

            $claimantId = User::query()->where('email', $row['claimant'])->value('id');

            if ($claimantId === null) {
                $this->command?->warn("User {$row['claimant']} not found, run UserSeeder first...");

                continue;
            }

            $supplierId = $row['supplier'] === null
                ? null
                : Supplier::query()->where('account_reference', $row['supplier'])->value('id');

            $purchaseOrderId = $row['purchase_order'] === null
                ? null
                : PurchaseOrder::query()->where('po_number', $row['purchase_order'])->value('id');

            unset($row['claimant'], $row['supplier'], $row['purchase_order']);

            (new Expense)->forceFill([
                ...$row,
                'user_id' => $claimantId,
                'created_by' => $claimantId,
                'supplier_id' => $supplierId,
                'purchase_order_id' => $purchaseOrderId,
                'total_amount' => bcadd($row['amount'], $row['tax_amount'], 2),
                'currency' => 'GBP',
                'status_id' => $draftId,
            ])->save();
        }
    }

    /**
     * Get the predefined expense records to seed.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getExpenses(): array
    {
        return [
            [
                'reference' => 'EXP-100001',
                'claimant' => 'manager@example.com',
                'supplier' => null,
                'purchase_order' => null,
                'description' => 'Return rail fare from Leicester to London for a client meeting',
                'category' => 'travel',
                'incurred_on' => now()->subDays(10)->toDateString(),
                'amount' => '86.40',
                'tax_amount' => '0.00',
                'payment_method' => 'card',
                'is_reimbursable' => false,
            ],
            [
                'reference' => 'EXP-100002',
                'claimant' => 'editor@example.com',
                'supplier' => 'NOS-001',
                'purchase_order' => 'PO-100001',
                'description' => 'Emergency printer toner for the main office',
                'category' => 'office',
                'incurred_on' => now()->subDays(7)->toDateString(),
                'amount' => '45.00',
                'tax_amount' => '9.00',
                'payment_method' => 'cash',
                'is_reimbursable' => true,
            ],
            [
                'reference' => 'EXP-100003',
                'claimant' => 'manager@example.com',
                'supplier' => 'MIT-002',
                'purchase_order' => 'PO-100002',
                'description' => 'USB-C docking station for a new starter',
                'category' => 'equipment',
                'incurred_on' => now()->subDays(3)->toDateString(),
                'amount' => '120.00',
                'tax_amount' => '24.00',
                'payment_method' => 'bank_transfer',
                'is_reimbursable' => true,
            ],
        ];
    }
}
