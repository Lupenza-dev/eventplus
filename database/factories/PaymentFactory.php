<?php

namespace Database\Factories;

use App\Models\Payment;
use App\Models\TicketPurchase;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ticket_purchase_id' => TicketPurchase::factory(),
            'amount' => fake()->randomFloat(2, 5000, 200000),
            'status' => Payment::STATUS_PENDING,
            'payment_date' => null,
            'payment_reference' => null,
        ];
    }

    /**
     * A payment the provider has confirmed.
     */
    public function paid(): static
    {
        return $this->state(fn (): array => [
            'status' => Payment::STATUS_PAID,
            'payment_date' => now(),
            'payment_reference' => 'PR'.fake()->unique()->numerify('##########'),
        ]);
    }
}
