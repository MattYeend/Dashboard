<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Milestone;
use App\Models\Organisation;
use App\Models\Project;
use Illuminate\Database\Seeder;

class MilestoneSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Milestones are child rows of a project, so they are seeded from
     * ProjectSeeder through seedForProject().
     */
    public function run(): void
    {
        // Intentionally empty. See ProjectSeeder.
    }

    /**
     * Seed the given milestone rows for a project.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function seedForProject(Organisation $organisation, Project $project, array $rows): void
    {
        foreach ($rows as $row) {
            $milestone = Milestone::withoutGlobalScope('organisation')
                ->where('organisation_id', $organisation->id)
                ->where('project_id', $project->id)
                ->where('title', $row['title'])
                ->first() ?? new Milestone;

            $isNew = ! $milestone->exists;

            $milestone->forceFill([
                'organisation_id' => $organisation->id,
                'project_id' => $project->id,
                'title' => $row['title'],
                'description' => $row['description'],
                'due_date' => $row['due_date'],
                'position' => $row['position'],
                'created_by' => $project->owner_id,
            ]);

            if ($isNew) {
                $milestone->forceFill(['completed_at' => $row['completed_at'] ?? null]);
            }

            $milestone->save();
        }
    }
}
