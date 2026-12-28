<?php

namespace Database\Factories\Trading;

use App\Models\Trading\Client;
use App\Models\Trading\Platform;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    protected $model = Client::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => fake()->uuid(),
            'platform_id' => fn () => Platform::query()->value('id') ?? Platform::factory(),
            'remote_id' => fake()->uuid(),
            'client_id' => fake()->unique()->numerify('C#####'),
            'full_name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'is_client' => true,
            'is_active' => true,
        ];
    }
}
