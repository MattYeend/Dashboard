<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use Illuminate\Database\Eloquent\Factories\Factory;
use Spatie\Multitenancy\Models\Tenant;

/**
 * @extends Factory<PurchaseOrderItem>
 */
class PurchaseOrderItemFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<PurchaseOrderItem>
     */
    protected $model = PurchaseOrderItem::class;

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
            'purchase_order_id' => PurchaseOrder::factory(),
            'product_id' => null,
            'position' => fake()->numberBetween(1, 10),
            'name' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'unit' => fake()->randomElement(['each', 'box', 'pack', 'kg']),
            'quantity' => fake()->numberBetween(1, 100),
            'unit_price' => fake()->randomFloat(2, 1, 500),
            'tax_rate' => fake()->randomElement([0, 5, 20]),
            'quantity_received' => 0,
            'line_total' => fn (array $attributes): string => number_format(
                round((float) $attributes['quantity'] * (float) $attributes['unit_price'], 2),
                2,
                '.',
                ''
            ),
            'line_tax' => fn (array $attributes): string => number_format(
                round(
                    round((float) $attributes['quantity'] * (float) $attributes['unit_price'], 2)
                    * (float) $attributes['tax_rate'] / 100,
                    2
                ),
                2,
                '.',
                ''
            ),
        ];
    }

    /**
     * Indicate that part of the quantity has been received.
     */
    public function received(float $quantity): static
    {
        return $this->state(fn (array $attributes) => [
            'quantity' => max((float) $attributes['quantity'], $quantity),
            'quantity_received' => $quantity,
        ]);
    }

    /**
     * Indicate that the item is soft-deleted.
     */
    public function deleted(): static
    {
        return $this->state(fn (array $attributes) => [
            'deleted_at' => now(),
        ]);
    }
}
