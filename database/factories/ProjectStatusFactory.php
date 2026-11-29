<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ProjectStatus;
use Illuminate\Database\Eloquent\Factories\Factory;
use Spatie\Multitenancy\Models\Tenant;

/**
 * @extends Factory<ProjectStatus>
 */
class ProjectStatusFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<ProjectStatus>
     */
    protected $model = ProjectStatus::class;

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
            'title' => $this->faker->unique()->words(3, true),
            'description' => $this->faker->optional()->sentence(),
            'system_key' => null,
            'background_colour' => $this->faker->hexColor(),
            'text_colour' => '#ffffff',
        ];
    }

    /**
     * Indicate that the status is a protected system status.
     */
    public function system(string $key = ProjectStatus::KEY_PLANNING): static
    {
        return $this->state(fn (array $attributes) => [
            'system_key' => $key,
        ]);
    }

    /**
     * Indicate that the status is soft-deleted.
     */
    public function deleted(): static
    {
        return $this->state(fn (array $attributes) => [
            'deleted_at' => now(),
        ]);
    }
}
