<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Supplier>
 */
class SupplierFactory extends Factory
{
    protected $model = Supplier::class;

    /**
     * Factories may use Faker: they only run under tests. Seeders must not.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->numerify('01### ######'),
            'website' => fake()->url(),
            'vat_number' => fake()->numerify('GB#########'),
            'registration_number' => fake()->numerify('########'),
            'account_reference' => fake()->bothify('ACC-####??'),
            'payment_terms_days' => fake()->randomElement([14, 30, 60]),
            'currency' => fake()->randomElement(config('currencies.allowed')),
            'account_manager_id' => null,
            'is_active' => true,
            'notes' => fake()->sentence(),
        ];
    }

    /**
     * Indicate that the supplier was soft deleted.
     */
    public function deleted(): static
    {
        return $this->state(fn (array $attributes) => [
            'deleted_at' => now(),
        ]);
    }
}
