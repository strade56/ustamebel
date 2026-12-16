<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->firstName().' '.fake()->lastName(),
            'phone' => '9989'.fake()->unique()->numerify('########'),
            'phone_verified_at' => now(),
            'locale' => 'uz',
        ];
    }
}
