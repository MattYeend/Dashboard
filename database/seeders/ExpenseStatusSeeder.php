<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\ExpenseStatus;
use Database\Seeders\Concerns\ResolvesDefaultOrganisation;
use Database\Seeders\Concerns\SeedsSystemStatuses;
use Illuminate\Database\Seeder;

class ExpenseStatusSeeder extends Seeder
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
     * Seed the system expense statuses for a specific organisation
     * without changing the current tenant.
     *
     * Safe to call repeatedly. Existing rows are matched by system key,
     * then title, and are never overwritten.
     */
    public function seedForOrganisation(int $organisationId): void
    {
        $this->seedSystemStatuses(
            ExpenseStatus::class,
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
                'system_key' => ExpenseStatus::KEY_DRAFT,
                'title' => 'Draft',
                'description' => 'Being prepared by the claimant.',
                'background_colour' => '#e2e8f0',
                'text_colour' => '#1a202c',
            ],
            [
                'system_key' => ExpenseStatus::KEY_SUBMITTED,
                'title' => 'Submitted',
                'description' => 'Sent for approval.',
                'background_colour' => '#bee3f8',
                'text_colour' => '#2b6cb0',
            ],
            [
                'system_key' => ExpenseStatus::KEY_APPROVED,
                'title' => 'Approved',
                'description' => 'Approved and awaiting payment.',
                'background_colour' => '#c6f6d5',
                'text_colour' => '#22543d',
            ],
            [
                'system_key' => ExpenseStatus::KEY_REJECTED,
                'title' => 'Rejected',
                'description' => 'Rejected by an approver.',
                'background_colour' => '#fed7d7',
                'text_colour' => '#742a2a',
            ],
            [
                'system_key' => ExpenseStatus::KEY_REIMBURSED,
                'title' => 'Reimbursed',
                'description' => 'Paid back to the claimant.',
                'background_colour' => '#e9d8fd',
                'text_colour' => '#44337a',
            ],
        ];
    }
}
