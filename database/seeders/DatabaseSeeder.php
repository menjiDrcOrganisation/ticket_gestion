<?php

namespace Database\Seeders;

use App\Models\TypeBillet;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(TypeEvenementSeeder::class);

        foreach (['Entrée générale', 'VIP', 'VVIP', 'Tribune d\'honneur'] as $nom) {
            TypeBillet::firstOrCreate(['nom_type' => $nom]);
        }

        $this->call(SuperAdminSeeder::class);

        // Données de démonstration : uniquement hors production (php artisan db:seed --class=DemoSeeder)
        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}
