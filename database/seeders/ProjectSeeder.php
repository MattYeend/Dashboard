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
     * Seed the projects, and their milestones, for the given organisation.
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
                'milestones' => [
                    [
                        'title' => 'Design sign-off',
                        'description' => 'New page designs approved by the client.',
                        'due_date' => '2026-12-18',
                        'position' => 1,
                    ],
                    [
                        'title' => 'Content migrated',
                        'description' => 'All existing pages moved to the new templates.',
                        'due_date' => '2027-01-29',
                        'position' => 2,
                    ],
                    [
                        'title' => 'Go live',
                        'description' => 'New website published and old site retired.',
                        'due_date' => '2027-02-26',
                        'position' => 3,
                    ],
                ],
            ],
            [
                'name' => 'Customer Onboarding Programme',
                'description' => 'Standardise onboarding for new customers.',
                'start_date' => '2026-11-02',
                'due_date' => '2027-01-29',
                'budget_hours' => 60,
                'status_key' => ProjectStatus::KEY_ACTIVE,
                'milestones' => [
                    [
                        'title' => 'Process mapped',
                        'description' => 'Current onboarding steps documented and agreed.',
                        'due_date' => '2026-11-20',
                        'completed_at' => '2026-11-19 16:30:00',
                        'position' => 1,
                    ],
                    [
                        'title' => 'Onboarding guide published',
                        'description' => 'Customer facing onboarding guide released.',
                        'due_date' => '2026-12-18',
                        'position' => 2,
                    ],
                    [
                        'title' => 'First cohort onboarded',
                        'description' => 'First group of customers onboarded using the new process.',
                        'due_date' => '2027-01-29',
                        'position' => 3,
                    ],
                ],
            ],
        ];

        $milestoneSeeder = app(MilestoneSeeder::class);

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

            $milestoneSeeder->seedForProject($organisation, $project, $row['milestones']);
        }
    }
}
