<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Supplier;
use Database\Seeders\Concerns\ResolvesDefaultOrganisation;
use Illuminate\Database\Seeder;

class SupplierSeeder extends Seeder
{
    use ResolvesDefaultOrganisation;

    /**
     * Run the database seeds.
     *
     * Keyed on account_reference, including soft-deleted rows, so it is safe
     * to re-run. The organisation is stamped by BelongsToOrganisation.
     */
    public function run(): void
    {
        $this->defaultOrganisation();

        foreach ($this->getSuppliers() as $supplier) {
            Supplier::withTrashed()->firstOrCreate(
                ['account_reference' => $supplier['account_reference']],
                $supplier
            );
        }
    }

    /**
     * Get the predefined supplier records to seed.
     *
     * The .example domain and these phone numbers are placeholders, so no
     * real business can be contacted by mistake.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getSuppliers(): array
    {
        return [
            [
                'name' => 'Northern Office Supplies Ltd',
                'email' => 'accounts@northern-office.example',
                'phone' => '01782 000111',
                'account_reference' => 'NOS-001',
                'payment_terms_days' => 30,
                'currency' => 'GBP',
                'is_active' => true,
                'notes' => 'Stationery and print consumables.',
            ],
            [
                'name' => 'Midlands IT Wholesale Ltd',
                'email' => 'sales@midlands-it.example',
                'phone' => '0116 000222',
                'account_reference' => 'MIT-002',
                'payment_terms_days' => 14,
                'currency' => 'GBP',
                'is_active' => true,
                'notes' => 'Hardware and peripherals.',
            ],
        ];
    }
}
