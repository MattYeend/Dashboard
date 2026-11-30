<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Spatie\Multitenancy\Models\Tenant;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<Project>
     */
    protected $model = Project::class;

    /**
     * Define the model's default state.
     *
     * Factories may use Faker because they only run under tests. Seeders must not.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = $this->faker->dateTimeBetween('now', '+1 month');
        $due = (clone $start)->modify('+'.$this->faker->numberBetween(7, 90).' days');

        return [
            'organisation_id' => Tenant::current()?->id,
            'name' => $this->faker->unique()->words(3, true),
            'description' => $this->faker->optional()->sentence(),
            'owner_id' => User::factory(),
            'company_id' => null,
            'start_date' => $start->format('Y-m-d'),
            'due_date' => $due->format('Y-m-d'),
            'completed_at' => null,
            'budget_hours' => $this->faker->randomFloat(2, 1, 500),
            'status_id' => fn (): int => $this->statusId(ProjectStatus::KEY_PLANNING),
        ];
    }

    /**
     * Indicate that the project is in the given system status.
     */
    public function withStatus(string $key): static
    {
        return $this->state(fn (array $attributes) => [
            'status_id' => fn (): int => $this->statusId($key),
        ]);
    }

    /**
     * Indicate that the project is active.
     */
    public function active(): static
    {
        return $this->withStatus(ProjectStatus::KEY_ACTIVE);
    }

    /**
     * Indicate that the project is on hold.
     */
    public function onHold(): static
    {
        return $this->withStatus(ProjectStatus::KEY_ON_HOLD);
    }

    /**
     * Indicate that the project is completed.
     */
    public function completed(): static
    {
        return $this->withStatus(ProjectStatus::KEY_COMPLETED)->state(fn (array $attributes) => [
            'completed_at' => now(),
        ]);
    }

    /**
     * Indicate that the project is cancelled.
     */
    public function cancelled(): static
    {
        return $this->withStatus(ProjectStatus::KEY_CANCELLED);
    }

    /**
     * Indicate that the project is soft-deleted.
     */
    public function deleted(): static
    {
        return $this->state(fn (array $attributes) => [
            'deleted_at' => now(),
        ]);
    }

    /**
     * Resolve the ID of a system status for the current organisation.
     *
     * Uses the seeded status when it exists, and otherwise creates it, so the
     * factory works in any tenant (the tenancy isolation tests create records
     * in organisations that have not run ProjectStatusSeeder).
     */
    private function statusId(string $key): int
    {
        $id = ProjectStatus::query()->where('system_key', $key)->value('id');

        if ($id !== null) {
            return (int) $id;
        }

        return ProjectStatus::factory()
            ->system($key)
            ->create(['title' => ucwords(str_replace('_', ' ', $key))])
            ->id;
    }
}
