<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Organisation;
use App\Models\ProjectStatus;
use Database\Seeders\Concerns\ResolvesDefaultOrganisation;
use Illuminate\Database\Seeder;

class ProjectStatusSeeder extends Seeder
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
     * Seed the system project statuses for the given organisation.
     */
    public function seedForOrganisation(Organisation $organisation): void
    {
        $rows = [
            [
                'system_key' => ProjectStatus::KEY_PLANNING,
                'title' => 'Planning',
                'description' => 'Scoping and preparing the work.',
                'background_colour' => '#64748b',
                'text_colour' => '#ffffff',
            ],
            [
                'system_key' => ProjectStatus::KEY_ACTIVE,
                'title' => 'Active',
                'description' => 'Work is under way.',
                'background_colour' => '#16a34a',
                'text_colour' => '#ffffff',
            ],
            [
                'system_key' => ProjectStatus::KEY_ON_HOLD,
                'title' => 'On Hold',
                'description' => 'Paused until further notice.',
                'background_colour' => '#d97706',
                'text_colour' => '#ffffff',
            ],
            [
                'system_key' => ProjectStatus::KEY_COMPLETED,
                'title' => 'Completed',
                'description' => 'All work is finished.',
                'background_colour' => '#2563eb',
                'text_colour' => '#ffffff',
            ],
            [
                'system_key' => ProjectStatus::KEY_CANCELLED,
                'title' => 'Cancelled',
                'description' => 'Stopped and will not be completed.',
                'background_colour' => '#dc2626',
                'text_colour' => '#ffffff',
            ],
        ];

        foreach ($rows as $row) {
            $status = ProjectStatus::withoutGlobalScope('organisation')
                ->where('organisation_id', $organisation->id)
                ->where('system_key', $row['system_key'])
                ->first() ?? new ProjectStatus;

            $status->forceFill([
                'organisation_id' => $organisation->id,
                ...$row,
            ])->save();
        }
    }
}
