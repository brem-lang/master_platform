<?php

namespace Database\Factories\Trading;

use App\Models\Trading\Platform;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Platform>
 */
class PlatformFactory extends Factory
{
    protected $model = Platform::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->numerify('Platform ####'),
            'url' => fake()->unique()->numerify('https://trading####.test/api'),
            'secret' => 'test-secret',
        ];
    }
}
