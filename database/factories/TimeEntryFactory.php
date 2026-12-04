<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\Timesheet;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Multitenancy\Models\Tenant;

/**
 * @extends Factory<TimeEntry>
 */
class TimeEntryFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<TimeEntry>
     */
    protected $model = TimeEntry::class;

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
            'user_id' => User::factory(),
            'timesheet_id' => null,
            'timeable_type' => (new Task())->getMorphClass(),
            'timeable_id' => Task::factory(),
            'entry_date' => CarbonImmutable::today()
                ->subDays($this->faker->numberBetween(0, 28))
                ->toDateString(),
            'duration_minutes' => $this->faker->numberBetween(15, 240),
            'description' => $this->faker->sentence(),
            'is_billable' => true,
            'started_at' => null,
            'ended_at' => null,
        ];
    }

    /**
     * Indicate the work item the time was logged against.
     */
    public function forTimeable(Model $timeable): static
    {
        return $this->state(fn (array $attributes) => [
            'timeable_type' => $timeable->getMorphClass(),
            'timeable_id' => $timeable->getKey(),
        ]);
    }

    /**
     * Indicate the user who logged the time.
     */
    public function forUser(User|int $user): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => $user instanceof User ? $user->id : $user,
        ]);
    }

    /**
     * Indicate the timesheet the entry counts towards.
     */
    public function forTimesheet(Timesheet $timesheet): static
    {
        return $this->state(fn (array $attributes) => [
            'timesheet_id' => $timesheet->id,
            'user_id' => $timesheet->user_id,
            'entry_date' => $timesheet->week_start->toDateString(),
        ]);
    }

    /**
     * Indicate that the time is not billable.
     */
    public function nonBillable(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_billable' => false,
        ]);
    }

    /**
     * Indicate that the time entry is soft-deleted.
     */
    public function deleted(): static
    {
        return $this->state(fn (array $attributes) => [
            'deleted_at' => now(),
        ]);
    }
}