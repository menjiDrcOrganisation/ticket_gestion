<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<\App\Models\TypeBillet> */
class TypeBilletFactory extends Factory
{
    public function definition(): array
    {
        return ['nom_type' => $this->faker->randomElement(['Standard', 'VIP', 'VVIP', 'Premium']).' '.$this->faker->unique()->numberBetween(1, 9999)];
    }
}
