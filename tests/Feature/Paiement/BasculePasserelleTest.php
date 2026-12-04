<?php

namespace Tests\Feature\Paiement;

use App\Enums\TransactionStatut;
use App\Models\AuditLog;
use App\Models\Parametre;
use App\Models\Transaction;
use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Administration › Paiement : bascule MaishaPay / FlexPay réservée au super administrateur. */
class BasculePasserelleTest extends TestCase
{
    use RefreshDatabase;

    private const FLEXPAY_OK = ['merchant' => 'KIMIA', 'token' => 'T', 'payment_url' => 'https://flexpay.test/pay', 'check_url' => 'https://flexpay.test/check', 'callback_secret' => null, 'timeout' => 5];

    private const MAISHAPAY_OK = ['mode' => '1', 'url' => 'https://maisha.test/pay', 'verify_url' => 'https://maisha.test/verify', 'public_key' => 'p', 'secret_key' => 's', 'callback_secret' => null];

    protected function setUp(): void
    {
        parent::setUp();
        config(['kimia.payments.flexpay' => self::FLEXPAY_OK, 'kimia.payments.maishapay' => self::MAISHAPAY_OK]);
    }

    private function manager(): PaymentGatewayManager
    {
        return new PaymentGatewayManager; // instance neuve : pas de passerelle gardée en mémoire entre deux réglages
    }

    public function test_admin_et_super_admin_voient_la_page(): void
    {
        $this->actingAs($this->admin())->get('/admin/paiement')->assertOk()->assertSee('seul le super administrateur peut changer');
        $this->actingAs($this->admin(super: true))->get('/admin/paiement')->assertOk()->assertDontSee('seul le super administrateur peut changer')->assertSee('Enregistrer');
    }

    public function test_seul_le_super_admin_peut_basculer(): void
    {
        $this->actingAs($this->admin())
            ->put('/admin/paiement', ['defaut' => 'flexpay', 'actives' => ['flexpay']])
            ->assertForbidden();
        $this->assertNull(Parametre::valeur(PaymentGatewayManager::PARAM_DEFAUT));

        $this->actingAs($this->admin(super: true))
            ->put('/admin/paiement', ['defaut' => 'flexpay', 'actives' => ['flexpay', 'maishapay']])
            ->assertRedirect('/admin/paiement')->assertSessionHas('success');

        $this->assertSame('flexpay', $this->manager()->defaultName());
        $this->assertEqualsCanonicalizing(['flexpay', 'maishapay'], $this->manager()->enabled());
        $this->assertTrue(AuditLog::where('route_name', 'admin.paiement.update')->exists(), 'la bascule est tracée dans le journal d\'audit');
    }

    public function test_impossible_d_activer_une_passerelle_mal_configuree(): void
    {
        config(['kimia.payments.flexpay.token' => null]);

        $this->actingAs($this->admin(super: true))
            ->put('/admin/paiement', ['defaut' => 'flexpay', 'actives' => ['flexpay']])
            ->assertSessionHasErrors('actives');

        $this->assertNull(Parametre::valeur(PaymentGatewayManager::PARAM_DEFAUT), 'rien n\'est enregistré');
    }

    public function test_les_contraintes_de_configuration_sont_controlees(): void
    {
        // FlexPay ne signe pas ses callbacks : un secret bloquerait tous les paiements.
        config(['kimia.payments.flexpay.callback_secret' => 'x']);
        $this->assertArrayHasKey('FLEXPAY_CALLBACK_SECRET', $this->manager()->missingConfiguration('flexpay'));

        // MaishaPay sans moyen de confirmer un paiement.
        config(['kimia.payments.maishapay.verify_url' => null]);
        $this->assertArrayHasKey('verification', $this->manager()->missingConfiguration('maishapay'));

        // En production : mode test interdit, HTTPS obligatoire, callback joignable.
        config(['kimia.payments.maishapay' => [...self::MAISHAPAY_OK, 'mode' => '0', 'verify_url' => 'http://maisha.test/verify'], 'app.url' => 'http://localhost', 'kimia.payments.callback_base_url' => null]);
        $this->app['env'] = 'production';
        $manquants = (new PaymentGatewayManager)->missingConfiguration('maishapay');
        $this->app['env'] = 'testing';

        $this->assertArrayHasKey('MOBILE_MONEY_GATEWAY_MODE', $manquants);
        $this->assertArrayHasKey('url_verify_url', $manquants);
        $this->assertArrayHasKey('callback', $manquants);
    }

    public function test_les_nouveaux_achats_suivent_la_passerelle_par_defaut(): void
    {
        $this->manager()->enregistrer('flexpay', ['flexpay']);
        $evenement = $this->evenementEnVente();

        $this->postJson('/api/v1/transactions/initier', $this->achat($evenement, ['passerelle' => null]))->assertCreated();
        $this->assertSame('flexpay', Transaction::first()->gateway);
    }

    public function test_une_passerelle_desactivee_est_refusee_aux_nouveaux_achats(): void
    {
        $this->manager()->enregistrer('flexpay', ['flexpay']);
        $evenement = $this->evenementEnVente();

        $this->postJson('/api/v1/transactions/initier', $this->achat($evenement, ['passerelle' => 'maishapay']))
            ->assertStatus(422);
        $this->assertSame(0, Transaction::count());
    }

    public function test_les_callbacks_d_une_passerelle_desactivee_sont_toujours_traites(): void
    {
        Mail::fake();
        $evenement = $this->evenementEnVente();
        $ref = $this->postJson('/api/v1/transactions/initier', $this->achat($evenement, ['passerelle' => 'fake']))->json('transaction.reference');
        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement")->assertOk();

        // Bascule pendant que le client valide son paiement
        $this->manager()->enregistrer('flexpay', ['flexpay']);

        $this->postJson('/api/v1/transactions/callback/fake', ['reference' => $ref, 'status' => 'SUCCESS'])->assertOk();
        $this->assertSame(TransactionStatut::PAYE, Transaction::first()->statut);
    }

    public function test_l_api_publique_liste_les_passerelles_actives(): void
    {
        $this->manager()->enregistrer('maishapay', ['maishapay', 'flexpay']);

        $this->getJson('/api/v1/transactions/passerelles')->assertOk()
            ->assertJsonPath('defaut', 'maishapay')
            ->assertJsonCount(2, 'passerelles')
            ->assertJsonFragment(['code' => 'flexpay', 'libelle' => 'FlexPay', 'defaut' => false]);
    }

    public function test_les_encaissements_sont_separes_par_passerelle_et_par_devise(): void
    {
        $evenement = $this->evenementEnVente();
        $creer = fn (string $gateway, string $devise, float $montant, TransactionStatut $statut = TransactionStatut::PAYE) => Transaction::create([
            ...$this->achatEnBase($evenement), 'gateway' => $gateway, 'devise' => $devise, 'montant' => $montant, 'statut' => $statut,
        ]);

        $creer('flexpay', 'USD', 10);
        $creer('flexpay', 'USD', 5);
        $creer('flexpay', 'CDF', 20000);
        $creer('maishapay', 'USD', 7);
        $creer('maishapay', 'USD', 99, TransactionStatut::ECHOUE); // non payé : exclu

        $totaux = Transaction::encaissementsParPasserelle();

        $this->assertSame(['total' => 15.0, 'n' => 2], $totaux['flexpay']['USD']);
        $this->assertSame(['total' => 20000.0, 'n' => 1], $totaux['flexpay']['CDF']);
        $this->assertSame(['total' => 7.0, 'n' => 1], $totaux['maishapay']['USD']);
        $this->assertArrayNotHasKey('CDF', $totaux['maishapay']);

        $this->actingAs($this->admin())->get('/admin/transactions')->assertOk()->assertSee('Encaissé par agrégateur');
    }

    /** Colonnes minimales d'une transaction, reprises d'un vrai achat. */
    private function achatEnBase($evenement): array
    {
        $ref = $this->postJson('/api/v1/transactions/initier', $this->achat($evenement, ['passerelle' => 'fake']))->json('transaction.reference');
        $tx = Transaction::where('reference', $ref)->first();
        $colonnes = collect($tx->getAttributes())->except(['id', 'reference', 'created_at', 'updated_at'])->all();
        $tx->delete();

        return [...$colonnes, 'reference' => 'CMD-TEST-'.uniqid()];
    }
}
