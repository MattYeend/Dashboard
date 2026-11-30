<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Milestone;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Spatie\Multitenancy\Models\Tenant;

/**
 * @extends Factory<Milestone>
 */
class MilestoneFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<Milestone>
     */
    protected $model = Milestone::class;

    /**
     * Define the model's default state.
     *
     * Factories may use Faker because they only run under tests. Seeders must not.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organisation_id' => Tenant::current()?->id,
            'project_id' => Project::factory(),
            'title' => $this->faker->unique()->words(3, true),
            'description' => $this->faker->optional()->sentence(),
            'due_date' => fn (array $attributes): string => $this->dueDateWithin($attributes['project_id']),
            'completed_at' => null,
            'position' => $this->faker->numberBetween(1, 10),
        ];
    }

    /**
     * Indicate that the milestone has been completed.
     */
    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'completed_at' => now(),
        ]);
    }

    /**
     * Indicate that the milestone is overdue: not completed and due in the past.
     */
    public function overdue(): static
    {
        return $this->state(fn (array $attributes) => [
            'completed_at' => null,
            'due_date' => now()->subDays(7)->toDateString(),
        ]);
    }

    /**
     * Indicate that the milestone is soft-deleted.
     */
    public function deleted(): static
    {
        return $this->state(fn (array $attributes) => [
            'deleted_at' => now(),
        ]);
    }

    /**
     * Pick a due date inside the parent project's start and due dates.
     *
     * Falls back to a window starting today when the project has no dates.
     */
    private function dueDateWithin(int $projectId): string
    {
        $project = Project::query()->findOrFail($projectId);

        $from = $project->start_date ?? CarbonImmutable::today();
        $to = $project->due_date ?? $from->addDays(90);

        if ($to->lt($from)) {
            $to = $from;
        }

        $days = max(0, (int) $from->diffInDays($to));

        return $from->addDays($this->faker->numberBetween(0, $days))->toDateString();
    }
}
