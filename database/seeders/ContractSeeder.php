<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Contract;
use App\Models\ContractStatus;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\Concerns\ResolvesDefaultOrganisation;
use Illuminate\Database\Seeder;

/**
 * Seeds real contracts for the default organisation. No Faker data.
 * Safe to run repeatedly: rows are keyed on contract number, including
 * soft-deleted rows.
 */
class ContractSeeder extends Seeder
{
    use ResolvesDefaultOrganisation;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->defaultOrganisation();

        $ownerId = User::query()->where('email', 'manager@example.com')->value('id');

        if ($ownerId === null) {
            $this->command?->warn('User manager@example.com not found, run UserSeeder first...');

            return;
        }

        foreach ($this->getContracts() as $row) {
            if (Contract::withTrashed()->where('contract_number', $row['contract_number'])->exists()) {
                continue;
            }

            $party = $row['party_model']::query()->where('name', $row['party_name'])->first();

            if ($party === null) {
                $this->command?->warn("{$row['party_name']} not found, contract {$row['contract_number']} skipped.");

                continue;
            }

            $statusId = ContractStatus::idForKey($row['status']);

            unset($row['party_model'], $row['party_name'], $row['status']);

            (new Contract)->forceFill([
                ...$row,
                'contractable_type' => $party->getMorphClass(),
                'contractable_id' => $party->getKey(),
                'owner_id' => $ownerId,
                'created_by' => $ownerId,
                'status_id' => $statusId,
            ])->save();
        }
    }

    /**
     * Get the predefined contract records to seed.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getContracts(): array
    {
        $startDate = now()->subMonths(2)->startOfMonth();
        $endDate = $startDate->copy()->addYear()->subDay();

        return [
            [
                'contract_number' => 'CON-100001',
                'party_model' => Company::class,
                'party_name' => 'Brightwave Software Ltd',
                'status' => ContractStatus::KEY_ACTIVE,
                'title' => 'Annual software support agreement',
                'description' => 'Support and maintenance for the client portal, including monthly updates.',
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'renewal_date' => $endDate->toDateString(),
                'notice_period_days' => 60,
                'auto_renews' => true,
                'renewal_term_months' => 12,
                'value' => '6000.00',
                'currency' => 'GBP',
                'billing_frequency' => 'annually',
                'signed_at' => $startDate->copy()->subWeek()->toDateString(),
            ],
            [
                'contract_number' => 'CON-100002',
                'party_model' => Supplier::class,
                'party_name' => 'Northern Office Supplies Ltd',
                'status' => ContractStatus::KEY_DRAFT,
                'title' => 'Office consumables supply agreement',
                'description' => 'Monthly delivery of stationery and printer consumables.',
                'start_date' => now()->addMonth()->startOfMonth()->toDateString(),
                'end_date' => null,
                'renewal_date' => null,
                'notice_period_days' => 30,
                'auto_renews' => false,
                'renewal_term_months' => null,
                'value' => '150.00',
                'currency' => 'GBP',
                'billing_frequency' => 'monthly',
                'signed_at' => null,
            ],
        ];
    }
}
