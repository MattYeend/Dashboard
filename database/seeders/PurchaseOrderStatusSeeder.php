<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\PurchaseOrderStatus;
use Database\Seeders\Concerns\ResolvesDefaultOrganisation;
use Database\Seeders\Concerns\SeedsSystemStatuses;
use Illuminate\Database\Seeder;

class PurchaseOrderStatusSeeder extends Seeder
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
     * Seed the system purchase order statuses for a specific organisation
     * without changing the current tenant.
     *
     * Safe to call repeatedly. Existing rows are matched by system key,
     * then title, and are never overwritten.
     */
    public function seedForOrganisation(int $organisationId): void
    {
        $this->seedSystemStatuses(
            PurchaseOrderStatus::class,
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
                'system_key' => PurchaseOrderStatus::KEY_DRAFT,
                'title' => 'Draft',
                'description' => 'Being prepared and can still be edited.',
                'background_colour' => '#e2e8f0',
                'text_colour' => '#1a202c',
            ],
            [
                'system_key' => PurchaseOrderStatus::KEY_SENT,
                'title' => 'Sent',
                'description' => 'Sent to the supplier and awaiting delivery.',
                'background_colour' => '#bee3f8',
                'text_colour' => '#2b6cb0',
            ],
            [
                'system_key' => PurchaseOrderStatus::KEY_PARTIALLY_RECEIVED,
                'title' => 'Partially Received',
                'description' => 'Some of the items have been delivered.',
                'background_colour' => '#fefcbf',
                'text_colour' => '#744210',
            ],
            [
                'system_key' => PurchaseOrderStatus::KEY_RECEIVED,
                'title' => 'Received',
                'description' => 'All of the items have been delivered.',
                'background_colour' => '#c6f6d5',
                'text_colour' => '#22543d',
            ],
            [
                'system_key' => PurchaseOrderStatus::KEY_CANCELLED,
                'title' => 'Cancelled',
                'description' => 'Cancelled before delivery.',
                'background_colour' => '#fed7d7',
                'text_colour' => '#742a2a',
            ],
        ];
    }
}
