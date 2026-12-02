<?php

use App\Enums\EvenementStatut;
use App\Enums\RetraitStatut;
use App\Enums\TransactionStatut;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Durcissement du schéma (audit technique Kimia Tickets) :
 * - statuts en chaînes contrôlées par des enums PHP (fin de l'incohérence enum SQL / validation) ;
 * - Soft Delete sur les données métier : un événement vendu ne disparaît plus ;
 * - code_billet unique ;
 * - colonnes de traçabilité (email du billet, réservation de stock, remboursement, retraits).
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---- Utilisateurs : désactivation de compte
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'actif')) {
                $table->boolean('actif')->default(true)->after('role');
            }
        });

        // ---- Événements
        Schema::table('evenements', function (Blueprint $table) {
            $table->string('statut', 20)->default(EvenementStatut::BROUILLON->value)->change();
        });
        Schema::table('evenements', function (Blueprint $table) {
            $table->text('statut_motif')->nullable()->after('statut');
            $table->timestamp('statut_change_at')->nullable()->after('statut_motif');
            $table->softDeletes();
            $table->index('statut');
        });
        $this->normalize('evenements', fn ($v) => EvenementStatut::fromLegacy($v)->value);

        // ---- Billets
        Schema::table('billets', function (Blueprint $table) {
            $table->string('statut', 20)->default('valide')->change();
        });
        $this->dedupeBilletCodes();
        Schema::table('billets', function (Blueprint $table) {
            $table->unique('code_billet');
            $table->softDeletes();
        });

        // ---- Stock par catégorie : on conserve la quantité initiale
        Schema::table('evenement_type_billets', function (Blueprint $table) {
            $table->integer('quantite_initiale')->nullable()->after('nombre_billet');
        });
        DB::table('evenement_type_billets')->orderBy('id')->each(function ($row) {
            $vendus = (int) DB::table('billets')
                ->where('evenement_id', $row->evenement_id)
                ->where('type_billet_id', $row->type_billet_id)
                ->sum('quantite');
            DB::table('evenement_type_billets')->where('id', $row->id)
                ->update(['quantite_initiale' => (int) $row->nombre_billet + $vendus]);
        });

        // ---- Transactions
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('statut', 30)->default(TransactionStatut::EN_ATTENTE->value)->change();
        });
        if (! Schema::hasColumn('transactions', 'email_client')) { // ajoutée par la branche dev (2026_10_29)
            Schema::table('transactions', fn (Blueprint $t) => $t->string('email_client')->nullable()->after('nom_complet_client'));
        }
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('gateway', 30)->nullable()->after('methode_paiement');
            $table->timestamp('stock_reserved_at')->nullable();
            $table->timestamp('stock_released_at')->nullable();
            $table->timestamp('ticket_email_sent_at')->nullable();
            $table->unsignedSmallInteger('ticket_email_attempts')->default(0);
            $table->string('ticket_email_error')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('refund_reference')->nullable();
            $table->text('refund_reason')->nullable();
            $table->index('statut');
            $table->index('paid_at');
        });
        $this->normalize('transactions', fn ($v) => TransactionStatut::fromLegacy($v)->value);
        DB::table('transactions')->whereNull('gateway')->update(['gateway' => 'maishapay']);

        // ---- Retraits
        Schema::table('retraits', function (Blueprint $table) {
            $table->string('devise', 3)->default('CDF')->after('montant');
            $table->text('motif')->nullable()->after('statut');
            $table->text('motif_refus')->nullable()->after('motif');
            $table->string('reference_paiement')->nullable()->after('motif_refus');
            $table->foreignId('traite_par')->nullable()->after('reference_paiement')->constrained('users')->nullOnDelete();
            $table->timestamp('traite_le')->nullable()->after('traite_par');
        });
        $this->normalize('retraits', fn ($v) => RetraitStatut::fromLegacy($v)->value);

        // ---- Journal des transactions (timeline réelle, remplace la timeline simulée)
        Schema::create('transaction_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained('transactions')->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('message');
            $table->json('data')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['transaction_id', 'created_at']);
        });

        // ---- Historique des passages au contrôle d'accès
        Schema::create('scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billet_id')->nullable()->constrained('billets')->nullOnDelete();
            $table->foreignId('evenement_id')->nullable()->constrained('evenements')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('code_scanne', 100);
            $table->unsignedInteger('quantite')->default(0);
            $table->string('resultat', 20); // accepte | refuse
            $table->string('motif', 60)->nullable();
            $table->unsignedInteger('restant_apres')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['evenement_id', 'created_at']);
            $table->index(['billet_id', 'created_at']);
        });

        // ---- Sanctum (absent du projet alors que le paquet est installé)
        if (! Schema::hasTable('personal_access_tokens')) {
            Schema::create('personal_access_tokens', function (Blueprint $table) {
                $table->id();
                $table->morphs('tokenable');
                $table->text('name');
                $table->string('token', 64)->unique();
                $table->text('abilities')->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('scans');
        Schema::dropIfExists('transaction_events');

        Schema::table('retraits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('traite_par');
            $table->dropColumn(['devise', 'motif', 'motif_refus', 'reference_paiement', 'traite_le']);
        });
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex(['statut']);
            $table->dropIndex(['paid_at']);
            $table->dropConstrainedForeignId('refunded_by');
            $table->dropColumn([
                'gateway', 'stock_reserved_at', 'stock_released_at', 'ticket_email_sent_at',
                'ticket_email_attempts', 'ticket_email_error', 'refunded_at', 'refund_reference', 'refund_reason',
            ]);
        });
        Schema::table('evenement_type_billets', fn (Blueprint $t) => $t->dropColumn('quantite_initiale'));
        Schema::table('billets', function (Blueprint $table) {
            $table->dropUnique(['code_billet']);
            $table->dropSoftDeletes();
        });
        Schema::table('evenements', function (Blueprint $table) {
            $table->dropIndex(['statut']);
            $table->dropSoftDeletes();
            $table->dropColumn(['statut_motif', 'statut_change_at']);
        });
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('actif'));
    }

    private function normalize(string $table, callable $map): void
    {
        foreach (DB::table($table)->select('statut')->distinct()->pluck('statut') as $value) {
            $target = $map($value);
            if ($target !== $value) {
                DB::table($table)->where('statut', $value)->update(['statut' => $target]);
            }
        }
    }

    private function dedupeBilletCodes(): void
    {
        $duplicates = DB::table('billets')
            ->select('code_billet')
            ->groupBy('code_billet')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('code_billet');

        foreach ($duplicates as $code) {
            $ids = DB::table('billets')->where('code_billet', $code)->orderBy('id')->pluck('id')->slice(1);
            foreach ($ids as $id) {
                DB::table('billets')->where('id', $id)->update(['code_billet' => $code.'-D'.$id]);
            }
        }
    }
};
