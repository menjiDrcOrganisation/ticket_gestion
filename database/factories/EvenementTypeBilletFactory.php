<?php

namespace Database\Factories;

use App\Models\Evenement;
use App\Models\TypeBillet;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<\App\Models\EvenementTypeBillet> */
class EvenementTypeBilletFactory extends Factory
{
    public function definition(): array
    {
        $stock = $this->faker->numberBetween(50, 500);

        return [
            'evenement_id' => Evenement::factory(),
            'type_billet_id' => TypeBillet::factory(),
            'nombre_billet' => $stock,
            'quantite_initiale' => $stock,
            'prix_unitaire' => $this->faker->randomElement([10000, 25000, 50000]),
            'devise' => 'CDF',
        ];
    }
}
