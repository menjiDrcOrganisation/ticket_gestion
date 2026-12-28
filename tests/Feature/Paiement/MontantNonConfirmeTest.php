<?php

namespace Tests\Feature\Paiement;

use App\Enums\TransactionStatut;
use App\Models\Billet;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Le callback MaishaPay réel ne contient ni montant ni devise (constaté en test le 07/12/2026) :
 * un « SUCCESS » seul ne doit jamais émettre de billet hors mode local assoupli.
 */
class MontantNonConfirmeTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_callback_signe_sans_montant_met_la_commande_en_controle(): void
    {
        $ref = $this->commandeMaishaPay(['callback_secret' => 'secret-test']);
        $corps = json_encode(['transactionReference' => $ref, 'transactionStatus' => 'SUCCESS', 'transactionId' => 278012]);

        $this->call('POST', '/api/v1/transactions/callback/maishapay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SIGNATURE' => hash_hmac('sha256', $corps, 'secret-test'),
        ], $corps)->assertOk();

        $tx = Transaction::first();
        $this->assertSame(TransactionStatut::ECHOUE, $tx->statut);
        $this->assertTrue($tx->enControle());
        $this->assertTrue($tx->events()->where('type', 'amount_missing')->exists());
        $this->assertSame(0, Billet::count());
        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement")->assertStatus(409)->assertJson(['code' => 'under_review']);
    }

    public function test_une_verification_fournisseur_sans_montant_n_emet_pas_de_billet(): void
    {
        $ref = $this->commandeMaishaPay(['verify_url' => 'https://maisha.test/verify'], ['transactionStatus' => 'SUCCESS']);

        $this->postJson('/api/v1/transactions/callback/maishapay', ['transactionReference' => $ref, 'transactionStatus' => 'SUCCESS'])->assertOk();

        $this->assertTrue(Transaction::first()->enControle());
        $this->assertSame(0, Billet::count());
    }

    public function test_en_local_assoupli_le_circuit_reste_testable_et_trace(): void
    {
        $this->app['env'] = 'local';
        config(['kimia.payments.relaxed_local_callback' => true]);
        $ref = $this->commandeMaishaPay();

        $this->postJson('/api/v1/transactions/callback/maishapay', ['transactionReference' => $ref, 'transactionStatus' => 'SUCCESS'])->assertOk();

        $tx = Transaction::first();
        $this->assertTrue($tx->isPaid());
        $this->assertTrue($tx->events()->where('type', 'amount_unverified')->exists());
    }

    private function commandeMaishaPay(array $config = [], ?array $verification = null): string
    {
        config(['kimia.payments.maishapay' => array_merge([
            'url' => 'https://maisha.test/pay', 'verify_url' => null, 'callback_secret' => null,
            'mode' => '0', 'public_key' => 'p', 'secret_key' => 's',
        ], $config)]);
        Http::fake([
            'maisha.test/pay' => Http::response(['transactionStatus' => 'PENDING']),
            'maisha.test/verify*' => Http::response($verification ?? []),
        ]);

        $evenement = $this->evenementEnVente();
        $ref = $this->postJson('/api/v1/transactions/initier', $this->achat($evenement, ['passerelle' => 'maishapay']))
            ->assertCreated()->json('transaction.reference');
        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement")->assertOk();

        return $ref;
    }
}
