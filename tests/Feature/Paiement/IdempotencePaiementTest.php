<?php

namespace Tests\Feature\Paiement;

use App\Enums\TransactionStatut;
use App\Jobs\SendTicketEmailJob;
use App\Models\Billet;
use App\Models\Transaction;
use App\Services\TicketPurchaseService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Quel que soit le nombre de clics, de requêtes ou de callbacks : une commande, un débit, un billet.
 */
class IdempotencePaiementTest extends TestCase
{
    use RefreshDatabase;

    private const CLE = '6f1c2b8e-4a7d-4e3b-9c1a-2d5e8f0a7b31';

    public function test_meme_cle_d_idempotence_une_seule_commande_et_une_seule_reservation(): void
    {
        $evenement = $this->evenementEnVente(stock: 10);

        $premiere = $this->postJson('/api/v1/transactions/initier', $this->achat($evenement), ['Idempotency-Key' => self::CLE])
            ->assertCreated();
        $seconde = $this->postJson('/api/v1/transactions/initier', $this->achat($evenement), ['Idempotency-Key' => self::CLE])
            ->assertOk()->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($premiere->json('transaction.reference'), $seconde->json('transaction.reference'));
        $this->assertSame(1, Transaction::count());
        $this->assertSame(8, $evenement->tarifs()->first()->nombre_billet, 'les places ne sont réservées qu\'une fois');
    }

    public function test_une_cle_reutilisee_pour_une_autre_demande_est_refusee(): void
    {
        $evenement = $this->evenementEnVente(stock: 10);

        $this->postJson('/api/v1/transactions/initier', $this->achat($evenement), ['Idempotency-Key' => self::CLE])->assertCreated();
        $this->postJson('/api/v1/transactions/initier', $this->achat($evenement, ['nombre_reel' => 3]), ['Idempotency-Key' => self::CLE])
            ->assertStatus(422);

        $this->assertSame(1, Transaction::count());
        $this->assertSame(8, $evenement->tarifs()->first()->nombre_billet);
    }

    public function test_une_cle_mal_formee_est_rejetee(): void
    {
        $evenement = $this->evenementEnVente();

        $this->postJson('/api/v1/transactions/initier', $this->achat($evenement), ['Idempotency-Key' => 'court'])->assertStatus(422);
        $this->assertSame(0, Transaction::count());
    }

    public function test_double_clic_sur_payer_un_seul_envoi_au_fournisseur(): void
    {
        $ref = $this->commandeFlexPay(['status' => '2']);

        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement")->assertOk();
        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement")->assertStatus(409);

        $this->assertSame(1, $this->envoisAuFournisseur());
    }

    public function test_pas_de_relance_tant_que_le_fournisseur_n_a_pas_confirme_l_echec(): void
    {
        $ref = $this->commandeFlexPay(['status' => '2']); // en attente chez FlexPay
        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement")->assertOk();

        $this->travel(3)->minutes();
        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement")->assertStatus(409);

        $this->assertSame(1, $this->envoisAuFournisseur());
        $this->assertSame(TransactionStatut::PAIEMENT_EN_COURS, Transaction::first()->statut);
    }

    public function test_relance_autorisee_si_le_fournisseur_confirme_l_echec(): void
    {
        $ref = $this->commandeFlexPay(['status' => '1']); // refusé chez FlexPay
        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement")->assertOk();

        $this->travel(3)->minutes();
        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement")->assertOk();

        $this->assertSame(2, $this->envoisAuFournisseur());
        $this->assertTrue(Transaction::first()->events()->where('type', 'previous_attempt_failed')->exists());
    }

    public function test_relancer_un_paiement_deja_reussi_confirme_la_commande_sans_nouveau_debit(): void
    {
        Mail::fake();
        $ref = $this->commandeFlexPay(['status' => '0', 'amount' => 20000, 'currency' => 'CDF']);
        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement")->assertOk();

        // Le callback n'est jamais arrivé ; le client reclique sur « Payer ».
        $this->travel(3)->minutes();
        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement")->assertStatus(409);

        $this->assertSame(1, $this->envoisAuFournisseur());
        $this->assertTrue(Transaction::first()->isPaid());
        $this->assertSame(1, Billet::count());
    }

    public function test_un_paiement_au_montant_incoherent_ne_peut_pas_etre_repaye(): void
    {
        $ref = $this->commandeFlexPay(['status' => '0', 'amount' => 1, 'currency' => 'CDF']);
        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement")->assertOk();
        $this->postJson('/api/v1/transactions/callback/flexpay', ['code' => '0', 'reference' => $ref]);
        $this->assertSame(TransactionStatut::ECHOUE, Transaction::first()->statut);

        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement")->assertStatus(409);
        $this->assertFalse($this->getJson("/api/v1/transactions/{$ref}/recapitulatif")->json('can_pay'));
        $this->assertTrue($this->getJson("/api/v1/transactions/{$ref}/confirmation")->json('en_controle'));

        $this->assertSame(1, $this->envoisAuFournisseur());
        $this->assertSame(0, Billet::count());
    }

    public function test_la_base_interdit_qu_un_billet_appartienne_a_deux_commandes(): void
    {
        Mail::fake();
        $evenement = $this->evenementEnVente();
        $ref = $this->postJson('/api/v1/transactions/initier', $this->achat($evenement))->json('transaction.reference');
        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement");
        $this->postJson('/api/v1/transactions/callback/fake', ['reference' => $ref, 'status' => 'SUCCESS'])->assertOk();
        $autre = $this->postJson('/api/v1/transactions/initier', $this->achat($evenement))->json('transaction.reference');

        $this->expectException(UniqueConstraintViolationException::class);
        Transaction::where('reference', $autre)->update(['billet_id' => Transaction::where('reference', $ref)->value('billet_id')]);
    }

    // ------------------------------------------------------------------ Webhooks

    public function test_un_callback_attend_si_la_commande_est_deja_en_traitement(): void
    {
        Mail::fake();
        config(['kimia.payments.lock_wait' => 0]);
        $ref = $this->commandeFakeEnCours();
        $verrou = Cache::lock('paiement:traitement:'.Transaction::first()->id, 90);
        $verrou->get(); // le planificateur ou un autre callback traite la commande

        $this->postJson('/api/v1/transactions/callback/fake', ['reference' => $ref, 'status' => 'SUCCESS'])->assertStatus(202);
        $this->assertSame(0, Billet::count());

        $verrou->release();
        $this->postJson('/api/v1/transactions/callback/fake', ['reference' => $ref, 'status' => 'SUCCESS'])->assertOk();
        $this->assertSame(1, Billet::count());
    }

    public function test_un_callback_d_echec_tardif_ne_fait_pas_regresser_une_commande_payee(): void
    {
        Mail::fake();
        $ref = $this->commandeFakeEnCours();
        $this->postJson('/api/v1/transactions/callback/fake', ['reference' => $ref, 'status' => 'SUCCESS'])->assertOk();

        $this->postJson('/api/v1/transactions/callback/fake', ['reference' => $ref, 'status' => 'FAILED'])
            ->assertOk()->assertJson(['message' => 'Transaction déjà traitée.']);

        $tx = Transaction::first();
        $this->assertTrue($tx->isPaid());
        $this->assertTrue($tx->events()->where('type', 'callback_ignored')->exists());
        $this->assertSame(1, Billet::count());
        Mail::assertSentCount(1);
    }

    public function test_un_callback_d_echec_rejoue_ne_libere_les_places_qu_une_fois(): void
    {
        $ref = $this->commandeFlexPay(['status' => '1']);
        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement")->assertOk();

        $this->postJson('/api/v1/transactions/callback/flexpay', ['code' => '1', 'reference' => $ref])->assertOk();
        $this->postJson('/api/v1/transactions/callback/flexpay', ['code' => '1', 'reference' => $ref])->assertOk();

        $tx = Transaction::first();
        $this->assertSame(TransactionStatut::ECHOUE, $tx->statut);
        $this->assertSame(1, $tx->events()->where('type', 'failed')->count());
        $this->assertSame(1, $tx->events()->where('type', 'stock_released')->count());
        $this->assertSame(100, $tx->evenement->tarifs()->first()->nombre_billet);
    }

    // ------------------------------------------------------------------ Réconciliation et jobs

    public function test_la_reconciliation_rejouee_emet_un_seul_billet_et_un_seul_email(): void
    {
        Mail::fake();
        $this->commandeFakeEnCours(); // callback jamais arrivé
        $this->travel(3)->minutes();

        $this->artisan('transactions:reconcilier')->assertSuccessful();
        $this->artisan('transactions:reconcilier')->assertSuccessful();

        $this->assertTrue(Transaction::first()->isPaid());
        $this->assertSame(1, Billet::count());
        Mail::assertSentCount(1);
    }

    public function test_le_planificateur_saute_une_commande_en_cours_de_traitement(): void
    {
        Mail::fake();
        $this->commandeFakeEnCours();
        $tx = Transaction::first();
        $this->travel(3)->minutes();
        $verrou = Cache::lock('paiement:traitement:'.$tx->id, 90);
        $verrou->get();

        $this->artisan('transactions:reconcilier')->assertSuccessful();
        $tx->update(['expires_at' => now()->subHour()]);
        $this->artisan('transactions:expirer')->assertSuccessful();

        $this->assertSame(TransactionStatut::PAIEMENT_EN_COURS, $tx->fresh()->statut, 'ni confirmée ni expirée pendant le traitement');
        $this->assertSame(0, Billet::count());

        $verrou->release();
        $this->artisan('transactions:reconcilier')->assertSuccessful();
        $this->assertTrue($tx->fresh()->isPaid());
    }

    public function test_l_envoi_automatique_du_billet_n_est_jamais_double(): void
    {
        Mail::fake();
        $ref = $this->commandeFakeEnCours();
        $this->postJson('/api/v1/transactions/callback/fake', ['reference' => $ref, 'status' => 'SUCCESS'])->assertOk();
        $id = Transaction::first()->id;

        SendTicketEmailJob::dispatch($id, automatique: true);
        Mail::assertSentCount(1);

        SendTicketEmailJob::dispatch($id); // renvoi demandé par le client ou l'admin
        Mail::assertSentCount(2);
    }

    public function test_un_email_mis_en_file_avant_la_mise_a_jour_est_toujours_envoye(): void
    {
        Mail::fake();
        $ref = $this->commandeFakeEnCours();
        $this->postJson('/api/v1/transactions/callback/fake', ['reference' => $ref, 'status' => 'SUCCESS'])->assertOk();
        Mail::assertSentCount(1);

        // Contenu sérialisé d'un job créé par l'ancienne version, sans la propriété $automatique.
        $ancien = sprintf('O:%d:"%s":1:{s:13:"transactionId";i:%d;}', strlen(SendTicketEmailJob::class), SendTicketEmailJob::class, Transaction::first()->id);
        $job = unserialize($ancien);

        $this->assertFalse($job->automatique);
        app()->call([$job, 'handle']);
        Mail::assertSentCount(2);
    }

    public function test_la_generation_du_pdf_n_ecrase_pas_un_remboursement(): void
    {
        Mail::fake();
        $ref = $this->commandeFakeEnCours();
        $this->postJson('/api/v1/transactions/callback/fake', ['reference' => $ref, 'status' => 'SUCCESS'])->assertOk();
        $tx = Transaction::first();
        $tx->update(['statut' => TransactionStatut::REMBOURSE]);

        app(TicketPurchaseService::class)->genererPdf($tx->fresh());

        $this->assertSame(TransactionStatut::REMBOURSE, $tx->fresh()->statut);
    }

    public function test_la_page_de_confirmation_n_interroge_le_fournisseur_qu_une_fois_par_fenetre(): void
    {
        $ref = $this->commandeFlexPay(['status' => '2']);
        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement")->assertOk();
        $this->travel(1)->minutes();

        foreach (range(1, 4) as $i) {
            $this->getJson("/api/v1/transactions/{$ref}/confirmation")->assertOk();
        }

        $this->assertSame(1, Http::recorded(fn (ClientRequest $r) => str_starts_with($r->url(), 'https://flexpay.test/check'))->count());
    }

    private function commandeFakeEnCours(): string
    {
        $evenement = $this->evenementEnVente();
        $ref = $this->postJson('/api/v1/transactions/initier', $this->achat($evenement))->json('transaction.reference');
        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement")->assertOk();

        return $ref;
    }

    /** Commande FlexPay dont l'API /check renvoie l'état donné. */
    private function commandeFlexPay(array $etatFournisseur): string
    {
        config(['kimia.payments.flexpay' => ['merchant' => 'M', 'token' => 'T', 'payment_url' => 'https://flexpay.test/pay', 'check_url' => 'https://flexpay.test/check', 'callback_secret' => null]]);
        Http::fake([
            'flexpay.test/pay' => Http::response(['code' => '0', 'orderNumber' => 'ORD-1']),
            'flexpay.test/check/*' => Http::response(['code' => '0', 'transaction' => $etatFournisseur]),
        ]);

        $evenement = $this->evenementEnVente();

        return $this->postJson('/api/v1/transactions/initier', $this->achat($evenement, ['passerelle' => 'flexpay']))
            ->assertCreated()->json('transaction.reference');
    }

    private function envoisAuFournisseur(): int
    {
        return Http::recorded(fn (ClientRequest $r) => $r->url() === 'https://flexpay.test/pay')->count();
    }
}
