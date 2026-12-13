<?php

namespace Database\Factories;

use App\Models\Donation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Donation>
 */
class DonationFactory extends Factory
{
    protected $model = Donation::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'donor_name' => fake()->name(),
            'donor_email' => fake()->safeEmail(),
            'order_id' => Donation::generateOrderId(),
            'donation_type' => fake()->randomElement(array_keys(Donation::TYPES)),
            'amount' => fake()->numberBetween(1, 100) * 10_000,
            'note' => fake()->optional()->sentence(),
            'status' => Donation::STATUS_PENDING,
            'snap_token' => null,
        ];
    }
}
