<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\ContractStatus;
use Database\Seeders\Concerns\ResolvesDefaultOrganisation;
use Database\Seeders\Concerns\SeedsSystemStatuses;
use Illuminate\Database\Seeder;

class ContractStatusSeeder extends Seeder
{
    use ResolvesDefaultOrganisation,
        SeedsSystemStatuses;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $organisation = $this->defaultOrganisation();

        $this->seedForOrganisation((int) $organisation->id);
    }

    /**
     * Seed the system contract statuses for a specific organisation
     * without changing the current tenant.
     *
     * Safe to call repeatedly. Existing rows are matched by system key,
     * then title, and are never overwritten.
     */
    public function seedForOrganisation(int $organisationId): void
    {
        $this->seedSystemStatuses(
            ContractStatus::class,
            $organisationId,
            $this->statuses()
        );
    }

    /**
     * The system statuses every organisation needs.
     *
     * @return array<int, array<string, string>>
     */
    private function statuses(): array
    {
        return [
            [
                'system_key' => ContractStatus::KEY_DRAFT,
                'title' => 'Draft',
                'description' => 'Being negotiated or prepared.',
                'background_colour' => '#e2e8f0',
                'text_colour' => '#1a202c',
            ],
            [
                'system_key' => ContractStatus::KEY_ACTIVE,
                'title' => 'Active',
                'description' => 'In force.',
                'background_colour' => '#c6f6d5',
                'text_colour' => '#22543d',
            ],
            [
                'system_key' => ContractStatus::KEY_EXPIRED,
                'title' => 'Expired',
                'description' => 'The end date has passed.',
                'background_colour' => '#feebc8',
                'text_colour' => '#7b341e',
            ],
            [
                'system_key' => ContractStatus::KEY_TERMINATED,
                'title' => 'Terminated',
                'description' => 'Ended early by either party.',
                'background_colour' => '#fed7d7',
                'text_colour' => '#742a2a',
            ],
        ];
    }
}
