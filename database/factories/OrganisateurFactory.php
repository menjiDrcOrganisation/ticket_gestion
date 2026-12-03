<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<\App\Models\Organisateur> */
class OrganisateurFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->state(['role' => 'organisateur']),
            'telephone' => '+2438'.$this->faker->numerify('########'),
        ];
    }
}
