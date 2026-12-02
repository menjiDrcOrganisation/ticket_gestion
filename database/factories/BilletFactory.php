<?php

namespace Database\Factories;

use App\Enums\BilletStatut;
use App\Models\Billet;
use App\Models\Evenement;
use App\Models\TypeBillet;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Billet> */
class BilletFactory extends Factory
{
    public function definition(): array
    {
        $qte = $this->faker->numberBetween(1, 4);

        return [
            'date_achat' => now(),
            'nom_auteur' => $this->faker->name(),
            'numero' => '+2438'.$this->faker->numerify('########'),
            'email' => $this->faker->safeEmail(),
            'code_billet' => 'KT-'.strtoupper($this->faker->unique()->bothify('????########')),
            'quantite' => $qte,
            'quantite_fictif' => $qte,
            'statut' => BilletStatut::VALIDE,
            'evenement_id' => Evenement::factory(),
            'type_billet_id' => TypeBillet::factory(),
        ];
    }
}
