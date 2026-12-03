<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Acteurs du système :
 * - super_admin : supervision en lecture seule (rôle distinct, plus un « admin avec un email particulier ») ;
 * - admin : gestion opérationnelle (événements, organisateurs, attribution) ;
 * - un événement peut être créé sans organisateur et attribué plus tard.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('organisateur')->change();
        });

        $superEmail = (string) config('app.super_admin_email', '');
        if ($superEmail !== '') {
            DB::table('users')->whereRaw('LOWER(email) = ?', [strtolower($superEmail)])->where('role', 'admin')
                ->update(['role' => 'super_admin']);
        }

        Schema::table('evenements', function (Blueprint $table) {
            $table->unsignedBigInteger('organisateur_id')->nullable()->change();
            $table->timestamp('organisateur_attribue_le')->nullable()->after('organisateur_id');
        });
        DB::table('evenements')->whereNotNull('organisateur_id')->update(['organisateur_attribue_le' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        DB::table('users')->where('role', 'super_admin')->update(['role' => 'admin']);
        Schema::table('evenements', fn (Blueprint $t) => $t->dropColumn('organisateur_attribue_le'));
    }
};
