<?php

namespace Database\Factories;

use App\Models\BotConversation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BotConversation>
 */
class BotConversationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'phone_number' => '2557'.fake()->unique()->numerify('########'),
            'last_interaction_id' => null,
            'context' => ['language' => 'en'],
            'last_activity_at' => now(),
        ];
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'last_interaction_id' => 'old-interaction',
            'last_activity_at' => now()->subMinutes(BotConversation::SESSION_TIMEOUT_MINUTES + 5),
        ]);
    }
}
