<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Organisation;
use App\Models\TimesheetStatus;
use Database\Seeders\Concerns\ResolvesDefaultOrganisation;
use Illuminate\Database\Seeder;

class TimesheetStatusSeeder extends Seeder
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
     * Seed the system timesheet statuses for the given organisation.
     */
    public function seedForOrganisation(Organisation $organisation): void
    {
        $rows = [
            [
                'system_key' => TimesheetStatus::KEY_DRAFT,
                'title' => 'Draft',
                'description' => 'Being filled in by the owner.',
                'background_colour' => '#64748b',
                'text_colour' => '#ffffff',
            ],
            [
                'system_key' => TimesheetStatus::KEY_SUBMITTED,
                'title' => 'Submitted',
                'description' => 'Awaiting approval.',
                'background_colour' => '#2563eb',
                'text_colour' => '#ffffff',
            ],
            [
                'system_key' => TimesheetStatus::KEY_APPROVED,
                'title' => 'Approved',
                'description' => 'Approved and locked.',
                'background_colour' => '#16a34a',
                'text_colour' => '#ffffff',
            ],
            [
                'system_key' => TimesheetStatus::KEY_REJECTED,
                'title' => 'Rejected',
                'description' => 'Returned for correction.',
                'background_colour' => '#dc2626',
                'text_colour' => '#ffffff',
            ],
        ];

        foreach ($rows as $row) {
            $status = TimesheetStatus::withoutGlobalScope('organisation')
                ->where('organisation_id', $organisation->id)
                ->where('system_key', $row['system_key'])
                ->first() ?? new TimesheetStatus;

            $status->forceFill([
                'organisation_id' => $organisation->id,
                ...$row,
            ])->save();
        }
    }
}
