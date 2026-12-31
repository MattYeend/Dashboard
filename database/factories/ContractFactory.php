<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Company;
use App\Models\Contract;
use App\Models\ContractStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Multitenancy\Models\Tenant;

/**
 * @extends Factory<Contract>
 */
class ContractFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<Contract>
     */
    protected $model = Contract::class;

    /**
     * Factories may use Faker: they only run under tests. Seeders must not.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startDate = now()->startOfDay();

        return [
            'organisation_id' => Tenant::current()?->id,
            'contractable_type' => (new Company)->getMorphClass(),
            'contractable_id' => Company::factory(),
            'title' => fake()->sentence(3),
            'description' => fake()->sentence(),
            'owner_id' => null,
            'start_date' => $startDate->toDateString(),
            'end_date' => $startDate->copy()->addYear()->toDateString(),
            'renewal_date' => $startDate->copy()->addYear()->toDateString(),
            'notice_period_days' => 30,
            'auto_renews' => false,
            'renewal_term_months' => 12,
            'value' => fake()->randomFloat(2, 100, 5000),
            'currency' => 'GBP',
            'billing_frequency' => 'annually',
            'signed_at' => null,
            'status_id' => ContractStatus::query()
                ->where('system_key', ContractStatus::KEY_DRAFT)
                ->value('id'),
            'meta' => null,
        ];
    }

    /**
     * Associate the contract with a given party.
     */
    public function forModel(Model $model): static
    {
        return $this->state(fn (array $attributes) => [
            'contractable_type' => $model->getMorphClass(),
            'contractable_id' => $model->getKey(),
        ]);
    }

    /**
     * Put the contract in a given system status.
     */
    public function withStatus(string $systemKey): static
    {
        return $this->state(fn (array $attributes) => [
            'status_id' => ContractStatus::idForKey($systemKey),
        ]);
    }

    /**
     * State for a soft-deleted contract.
     */
    public function deleted(?User $deletedBy = null): static
    {
        return $this->state(fn (array $attributes) => [
            'deleted_at' => now(),
            'deleted_by' => $deletedBy?->id,
        ]);
    }
}
