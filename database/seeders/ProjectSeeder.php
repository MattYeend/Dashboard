<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Organisation;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\User;
use Database\Seeders\Concerns\ResolvesDefaultOrganisation;
use Illuminate\Database\Seeder;

class ProjectSeeder extends Seeder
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
     * Seed the projects for the given organisation.
     */
    public function seedForOrganisation(Organisation $organisation): void
    {
        $ownerId = User::query()->orderBy('id')->value('id');

        if ($ownerId === null) {
            $this->command?->warn('No users found, skipping project seeding...');

            return;
        }

        $statuses = ProjectStatus::withoutGlobalScope('organisation')
            ->where('organisation_id', $organisation->id)
            ->whereNotNull('system_key')
            ->pluck('id', 'system_key');

        if ($statuses->isEmpty()) {
            $this->command?->warn('No project statuses found, skipping project seeding...');

            return;
        }

        $companyId = Company::withoutGlobalScope('organisation')
            ->where('organisation_id', $organisation->id)
            ->orderBy('id')
            ->value('id');

        $rows = [
            [
                'name' => 'Website Refresh',
                'description' => 'Refresh the public website and move it to the new design system.',
                'start_date' => '2026-12-01',
                'due_date' => '2027-02-26',
                'budget_hours' => 120,
                'status_key' => ProjectStatus::KEY_PLANNING,
            ],
            [
                'name' => 'Customer Onboarding Programme',
                'description' => 'Standardise onboarding for new customers.',
                'start_date' => '2026-11-02',
                'due_date' => '2027-01-29',
                'budget_hours' => 60,
                'status_key' => ProjectStatus::KEY_ACTIVE,
            ],
        ];

        foreach ($rows as $row) {
            $statusId = $statuses->get($row['status_key']);

            if ($statusId === null) {
                continue;
            }

            $project = Project::withoutGlobalScope('organisation')
                ->where('organisation_id', $organisation->id)
                ->where('name', $row['name'])
                ->first() ?? new Project;

            $project->forceFill([
                'organisation_id' => $organisation->id,
                'name' => $row['name'],
                'description' => $row['description'],
                'owner_id' => $ownerId,
                'company_id' => $companyId,
                'start_date' => $row['start_date'],
                'due_date' => $row['due_date'],
                'budget_hours' => $row['budget_hours'],
                'status_id' => $statusId,
            ])->save();
        }
    }
}
