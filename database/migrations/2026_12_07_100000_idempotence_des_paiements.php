<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Garanties anti-doublon au niveau de la base (les contrôles applicatifs ne suffisent pas sous concurrence) :
 * - idempotency_key UNIQUE : une même demande d'achat (double clic, renvoi réseau) ne crée qu'une commande ;
 * - billet_id UNIQUE : un billet ne peut être rattaché qu'à une seule commande.
 *
 * Si des commandes partagent déjà un billet, la migration s'arrête sans rien modifier :
 * ce sont des données financières, elles doivent être arbitrées à la main.
 */
return new class extends Migration
{
    public function up(): void
    {
        $doublons = DB::table('transactions')
            ->select('billet_id', DB::raw('COUNT(*) as n'))
            ->whereNotNull('billet_id')
            ->groupBy('billet_id')
            ->having('n', '>', 1)
            ->pluck('billet_id');

        if ($doublons->isNotEmpty()) {
            throw new RuntimeException(
                'Migration interrompue : plusieurs commandes partagent le même billet (billet_id : '
                .$doublons->implode(', ').'). Corrigez ces commandes avant de relancer.'
            );
        }

        Schema::table('transactions', function (Blueprint $table) {
            $table->string('idempotency_key', 64)->nullable()->after('reference');
            $table->unique('idempotency_key');
            $table->unique('billet_id');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropUnique(['billet_id']);
            $table->dropUnique(['idempotency_key']);
            $table->dropColumn('idempotency_key');
        });
    }
};
