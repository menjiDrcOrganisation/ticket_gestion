<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Moindre privilège : chaque contrôleur (scanneur) appartient à un organisateur,
 * qui l'affecte à un ou plusieurs de ses événements.
 * L'ancien lien unique evenements.scanneur_id est repris dans la table d'affectation,
 * puis n'est plus utilisé (colonne conservée pour ne rien détruire).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scanneurs', function (Blueprint $table) {
            $table->foreignId('organisateur_id')->nullable()->after('user_id')->constrained('organisateurs')->nullOnDelete();
        });

        Schema::create('evenement_scanneur', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evenement_id')->constrained('evenements')->cascadeOnDelete();
            $table->foreignId('scanneur_id')->constrained('scanneurs')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['evenement_id', 'scanneur_id']);
        });

        $liens = DB::table('evenements')->whereNotNull('scanneur_id')->get(['id', 'scanneur_id', 'organisateur_id']);
        foreach ($liens as $lien) {
            DB::table('evenement_scanneur')->insertOrIgnore([
                'evenement_id' => $lien->id,
                'scanneur_id' => $lien->scanneur_id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($lien->organisateur_id) {
                DB::table('scanneurs')->where('id', $lien->scanneur_id)->whereNull('organisateur_id')
                    ->update(['organisateur_id' => $lien->organisateur_id]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('evenement_scanneur');
        Schema::table('scanneurs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organisateur_id');
        });
    }
};
