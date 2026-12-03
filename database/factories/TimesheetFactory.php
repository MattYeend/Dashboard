<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Timesheet;
use App\Models\TimesheetStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Spatie\Multitenancy\Models\Tenant;

/**
 * @extends Factory<Timesheet>
 */
class TimesheetFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<Timesheet>
     */
    protected $model = Timesheet::class;

    /**
     * Define the model's default state.
     *
     * Factories may use Faker because they only run under tests. Seeders must not.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $monday = CarbonImmutable::today()
            ->startOfWeek(CarbonInterface::MONDAY)
            ->subWeeks($this->faker->numberBetween(0, 52));

        return [
            'organisation_id' => Tenant::current()?->id,
            'user_id' => User::factory(),
            'week_start' => $monday->toDateString(),
            'total_minutes' => 0,
            'submitted_at' => null,
            'approved_at' => null,
            'approved_by' => null,
            'rejected_at' => null,
            'rejection_reason' => null,
            'status_id' => fn (): int => $this->statusId(TimesheetStatus::KEY_DRAFT),
        ];
    }

    /**
     * Indicate that the timesheet is in the given system status.
     */
    public function withStatus(string $key): static
    {
        return $this->state(fn (array $attributes) => [
            'status_id' => fn (): int => $this->statusId($key),
        ]);
    }

    /**
     * Indicate that the timesheet has been submitted for approval.
     */
    public function submitted(): static
    {
        return $this->withStatus(TimesheetStatus::KEY_SUBMITTED)->state(fn (array $attributes) => [
            'submitted_at' => now(),
        ]);
    }

    /**
     * Indicate that the timesheet has been approved.
     */
    public function approved(): static
    {
        return $this->withStatus(TimesheetStatus::KEY_APPROVED)->state(fn (array $attributes) => [
            'submitted_at' => now()->subDay(),
            'approved_at' => now(),
            'approved_by' => User::factory(),
        ]);
    }

    /**
     * Indicate that the timesheet has been rejected.
     */
    public function rejected(): static
    {
        return $this->withStatus(TimesheetStatus::KEY_REJECTED)->state(fn (array $attributes) => [
            'submitted_at' => now()->subDay(),
            'rejected_at' => now(),
            'rejection_reason' => 'Hours do not match the project record.',
        ]);
    }

    /**
     * Indicate that the timesheet is soft-deleted.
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
     * Uses the seeded status when it exists, and otherwise creates it.
     */
    private function statusId(string $key): int
    {
        $id = TimesheetStatus::query()->where('system_key', $key)->value('id');

        if ($id !== null) {
            return (int) $id;
        }

        return TimesheetStatus::factory()
            ->system($key)
            ->create(['title' => ucwords(str_replace('_', ' ', $key))])
            ->id;
    }
}
