<?php

namespace Database\Factories;

use App\Enums\EvenementStatut;
use App\Models\Organisateur;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<\App\Models\Evenement> */
class EvenementFactory extends Factory
{
    public function definition(): array
    {
        $debut = now()->addDays($this->faker->numberBetween(5, 60))->setTime(19, 0);
        $nom = $this->faker->randomElement(['Concert live', 'Nuit de la rumba', 'Gala de charité', 'Stand-up Kinshasa', 'Festival urbain']).' '.$this->faker->unique()->numberBetween(1, 99999);

        return [
            'organisateur_id' => Organisateur::factory(),
            'scanneur_id' => null,
            'url_evenement' => Str::slug($nom),
            'nom' => $nom,
            'date_debut' => $debut,
            'date_fin' => $debut->copy()->addHours(5),
            'adresse' => $this->faker->streetAddress().', Gombe',
            'salle' => $this->faker->randomElement(['Salle des Fêtes', 'Stade des Martyrs', 'Fleuve Congo Hôtel', 'Halle de la Gombe']),
            'heure_debut' => '19:00',
            'heure_fin' => '23:59',
            'statut' => EvenementStatut::OUVERT,
        ];
    }

    public function statut(EvenementStatut $statut): static
    {
        return $this->state(['statut' => $statut]);
    }
}
