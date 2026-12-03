<?php

namespace Tests\Feature;

use App\Enums\EvenementStatut;
use App\Enums\TransactionStatut;
use App\Mail\BilletAcheteMail;
use App\Models\Billet;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PurchaseFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_parcours_complet_initier_payer_billet_email(): void
    {
        Mail::fake();
        $evenement = $this->evenementEnVente(stock: 10, prix: 15000);

        $init = $this->postJson('/api/v1/transactions/initier', $this->achat($evenement))->assertCreated();
        $ref = $init->json('transaction.reference');
        $this->assertSame(30000.0, (float) $init->json('transaction.billet.montant_total'));
        $this->assertSame(8, $evenement->tarifs()->first()->nombre_billet, 'les places sont réservées dès l\'initiation');

        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement")->assertOk()->assertJson(['pending' => true]);

        $this->postJson('/api/v1/transactions/callback/fake', ['reference' => $ref, 'status' => 'SUCCESS'])
            ->assertOk()->assertJson(['status' => true]);

        $tx = Transaction::where('reference', $ref)->first();
        $this->assertSame(TransactionStatut::PAYE, $tx->statut);
        $this->assertNotNull($tx->paid_at);
        $this->assertNotNull($tx->billet);
        $this->assertSame(2, $tx->billet->quantite);
        $this->assertMatchesRegularExpression('/^KT-[A-Z2-9]{12}$/', $tx->billet->code_billet);
        Storage::disk('public')->assertExists($tx->billet->billetImage);
        $this->assertSame(8, $evenement->tarifs()->first()->nombre_billet, 'pas de double décompte à la confirmation');

        Mail::assertSent(BilletAcheteMail::class, fn ($m) => $m->hasTo('grace@example.com'));
        $this->assertNotNull($tx->fresh()->ticket_email_sent_at);

        $conf = $this->getJson("/api/v1/transactions/{$ref}/confirmation")->assertOk();
        $this->assertTrue($conf->json('paye'));
        $this->assertNotNull($conf->json('billet_url'));
        $this->get("/api/v1/transactions/{$ref}/download-billet")->assertOk()->assertDownload();

        $types = $tx->events()->pluck('type')->all();
        foreach (['created', 'stock_reserved', 'payment_started', 'callback_received', 'verified', 'paid', 'ticket_generated', 'email_sent'] as $attendu) {
            $this->assertContains($attendu, $types, "étape {$attendu} absente du journal");
        }
    }

    public function test_le_callback_est_idempotent(): void
    {
        Mail::fake();
        $evenement = $this->evenementEnVente();
        $ref = $this->postJson('/api/v1/transactions/initier', $this->achat($evenement))->json('transaction.reference');
        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement");

        $this->postJson('/api/v1/transactions/callback/fake', ['reference' => $ref, 'status' => 'SUCCESS'])->assertOk();
        $this->postJson('/api/v1/transactions/callback/fake', ['reference' => $ref, 'status' => 'SUCCESS'])->assertOk();

        $this->assertSame(1, Billet::count());
        Mail::assertSentCount(1);
    }

    public function test_la_vente_est_refusee_si_l_evenement_est_suspendu(): void
    {
        $evenement = $this->evenementEnVente(statut: EvenementStatut::SUSPENDU);

        $this->postJson('/api/v1/transactions/initier', $this->achat($evenement))
            ->assertStatus(422)->assertJson(['code' => 'sales_closed']);
    }

    public function test_stock_insuffisant(): void
    {
        $evenement = $this->evenementEnVente(stock: 1);

        $this->postJson('/api/v1/transactions/initier', $this->achat($evenement, ['nombre_reel' => 2]))
            ->assertStatus(422)->assertJson(['code' => 'sold_out']);
    }

    public function test_le_paiement_refuse_libere_les_places(): void
    {
        $evenement = $this->evenementEnVente(stock: 5);
        $ref = $this->postJson('/api/v1/transactions/initier', $this->achat($evenement, ['numero_client' => '+243810000000']))->json('transaction.reference');
        $this->assertSame(3, $evenement->tarifs()->first()->nombre_billet);

        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement")->assertStatus(502);
        // le client peut réessayer tant que la réservation court ; la confirmation fournisseur d'échec libère les places
        $this->postJson('/api/v1/transactions/callback/fake', ['reference' => $ref, 'status' => 'FAILED']);

        $this->assertSame(TransactionStatut::ECHOUE, Transaction::first()->statut);
        $this->assertSame(5, $evenement->tarifs()->first()->nombre_billet);
        $this->assertSame(0, Billet::count());
    }

    public function test_les_commandes_expirees_liberent_les_places(): void
    {
        $evenement = $this->evenementEnVente(stock: 5);
        $this->postJson('/api/v1/transactions/initier', $this->achat($evenement))->assertCreated();
        Transaction::query()->update(['expires_at' => now()->subHour()]);

        $this->artisan('transactions:expirer')->assertSuccessful();

        $this->assertSame(TransactionStatut::EXPIRE, Transaction::first()->statut);
        $this->assertSame(5, $evenement->tarifs()->first()->nombre_billet);
    }

    public function test_montant_incoherent_bloque_l_emission_du_billet(): void
    {
        config(['kimia.payments.flexpay' => ['merchant' => 'M', 'token' => 'T', 'payment_url' => 'https://flexpay.test/pay', 'check_url' => 'https://flexpay.test/check', 'callback_secret' => null]]);
        Http::fake([
            'flexpay.test/pay' => Http::response(['code' => '0', 'orderNumber' => 'ORD-1']),
            'flexpay.test/check/*' => Http::response(['code' => '0', 'transaction' => ['status' => '0', 'amount' => 1, 'currency' => 'CDF']]),
        ]);
        $evenement = $this->evenementEnVente();
        $ref = $this->postJson('/api/v1/transactions/initier', $this->achat($evenement, ['passerelle' => 'flexpay']))->json('transaction.reference');
        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement")->assertOk();

        $this->postJson('/api/v1/transactions/callback/flexpay', ['code' => '0', 'reference' => $ref, 'amount' => 20000, 'currency' => 'CDF']);

        $tx = Transaction::first();
        $this->assertSame(TransactionStatut::ECHOUE, $tx->statut);
        $this->assertSame(0, Billet::count());
        $this->assertTrue($tx->events()->where('type', 'amount_mismatch')->exists());
    }

    public function test_flexpay_confirme_le_paiement_via_l_api_de_verification(): void
    {
        Mail::fake();
        config(['kimia.payments.flexpay' => ['merchant' => 'KIMIA', 'token' => 'T', 'payment_url' => 'https://flexpay.test/pay', 'check_url' => 'https://flexpay.test/check', 'callback_secret' => null]]);
        $evenement = $this->evenementEnVente(prix: 10, devise: 'USD');
        Http::fake([
            'flexpay.test/pay' => Http::response(['code' => '0', 'message' => 'ok', 'orderNumber' => 'ORD-42']),
            'flexpay.test/check/ORD-42' => Http::response(['code' => '0', 'transaction' => ['status' => '0', 'amount' => 20, 'currency' => 'USD']]),
        ]);

        $ref = $this->postJson('/api/v1/transactions/initier', $this->achat($evenement, ['passerelle' => 'flexpay', 'numero_client' => '0812345678']))->json('transaction.reference');
        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement")->assertOk();

        Http::assertSent(fn ($r) => $r->url() === 'https://flexpay.test/pay'
            && $r['merchant'] === 'KIMIA' && $r['phone'] === '243812345678' && $r['currency'] === 'USD' && $r->hasHeader('Authorization', 'Bearer T'));

        // Le callback seul ne suffit pas : la confirmation vient de /check/{orderNumber}
        $this->postJson('/api/v1/transactions/callback/flexpay', ['code' => '0', 'reference' => $ref])->assertOk();

        $this->assertSame(TransactionStatut::PAYE, Transaction::first()->statut);
        $this->assertSame('ORD-42', Transaction::first()->provider_reference);
    }

    public function test_un_callback_signe_invalide_est_rejete(): void
    {
        config(['kimia.payments.flexpay' => ['merchant' => 'M', 'token' => 'T', 'payment_url' => 'https://flexpay.test/pay', 'check_url' => 'https://flexpay.test/check', 'callback_secret' => 'secret']]);
        Http::fake(['flexpay.test/pay' => Http::response(['code' => '0', 'orderNumber' => 'ORD-9'])]);
        $evenement = $this->evenementEnVente();
        $ref = $this->postJson('/api/v1/transactions/initier', $this->achat($evenement, ['passerelle' => 'flexpay']))->json('transaction.reference');

        $this->postJson('/api/v1/transactions/callback/flexpay', ['code' => '0', 'reference' => $ref], ['X-Signature' => 'faux'])->assertUnauthorized();
        $this->assertSame(0, Billet::count());
    }

    public function test_sans_verification_ni_signature_le_callback_ne_suffit_pas(): void
    {
        // MaishaPay sans MOBILE_MONEY_VERIFY_URL ni secret : l'ancien code acceptait le callback seul.
        config(['kimia.payments.maishapay' => ['url' => 'https://maisha.test/pay', 'verify_url' => null, 'callback_secret' => null, 'mode' => '1', 'public_key' => 'p', 'secret_key' => 's']]);
        Http::fake(['maisha.test/pay' => Http::response(['transactionStatus' => 'PENDING'])]);
        $evenement = $this->evenementEnVente();
        $ref = $this->postJson('/api/v1/transactions/initier', $this->achat($evenement, ['passerelle' => 'maishapay']))->json('transaction.reference');
        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement");

        $this->postJson('/api/v1/transactions/callback', ['transactionReference' => $ref, 'transactionStatus' => 'SUCCESS', 'amount' => 20000])
            ->assertStatus(202);

        $this->assertSame(0, Billet::count());
        $this->assertSame(TransactionStatut::PAIEMENT_EN_COURS, Transaction::first()->statut);
    }

    public function test_l_ancien_achat_direct_est_desactive(): void
    {
        $this->postJson('/api/v1/billet/achatBillet', [])->assertStatus(410);
    }

    public function test_validation_des_donnees_d_achat(): void
    {
        $evenement = $this->evenementEnVente();

        $this->postJson('/api/v1/transactions/initier', $this->achat($evenement, ['service' => 'PAYPAL']))->assertStatus(422);
        $this->postJson('/api/v1/transactions/initier', $this->achat($evenement, ['nombre_reel' => 500]))->assertStatus(422);
        $this->postJson('/api/v1/transactions/initier', $this->achat($evenement, ['numero_client' => 'abc']))->assertStatus(422);
    }

    public function test_la_passerelle_simulee_est_refusee_hors_local(): void
    {
        $this->app['env'] = 'staging';
        $evenement = $this->evenementEnVente();

        $this->postJson('/api/v1/transactions/initier', $this->achat($evenement, ['passerelle' => 'fake']))->assertStatus(422);
        $this->assertFalse(\App\Services\Payments\PaymentGatewayManager::fakeAllowed());
    }
}
