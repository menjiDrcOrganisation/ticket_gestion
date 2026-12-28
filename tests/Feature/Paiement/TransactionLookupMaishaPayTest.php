<?php

namespace Tests\Feature\Paiement;

use App\Enums\TransactionStatut;
use App\Models\Billet;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Vérification MaishaPay (« Transaction Lookup ») : POST /api/transaction/rest/v2/check?useRef=1,
 * notre référence dans transactionId. Réponses calquées sur la documentation REST MaishaPay.
 * Le callback MaishaPay n'est pas signé : seul ce lookup fait foi en production.
 */
class TransactionLookupMaishaPayTest extends TestCase
{
    use RefreshDatabase;

    private const LOOKUP = 'https://marchand.test/api/transaction/rest/v2/check';

    public function test_la_requete_suit_le_contrat_maishapay(): void
    {
        $ref = $this->commande(fn (Transaction $tx) => $this->reponse($tx, 'PENDING'));

        $this->notifier($ref);

        Http::assertSent(fn (Request $r) => $r->url() === self::LOOKUP.'?useRef=1'
            && $r->method() === 'POST'
            && $r['transactionId'] === $ref
            && $r['gatewayMode'] === 1
            && $r['publicApiKey'] === 'p'
            && $r['secretApiKey'] === 's');
        $this->assertSame(TransactionStatut::PAIEMENT_EN_COURS, Transaction::first()->statut);
    }

    public function test_un_lookup_success_avec_le_bon_montant_emet_le_billet(): void
    {
        // order.cost.amount = prix de la commande ; total inclut les frais MaishaPay et ne doit pas être comparé.
        $ref = $this->commande(fn (Transaction $tx) => $this->reponse($tx, 'SUCCESS'));

        $this->notifier($ref);

        $tx = Transaction::first();
        $this->assertTrue($tx->isPaid());
        $this->assertFalse($tx->enControle());
        $this->assertSame(1, Billet::count());
    }

    public function test_un_lookup_failed_fait_echouer_la_commande(): void
    {
        $ref = $this->commande(fn (Transaction $tx) => $this->reponse($tx, 'FAILED', statusCode: 400));

        $this->notifier($ref, 'FAILED');

        $tx = Transaction::first();
        $this->assertSame(TransactionStatut::ECHOUE, $tx->statut);
        $this->assertFalse($tx->enControle());
        $this->assertSame(0, Billet::count());
    }

    public function test_un_montant_different_met_la_commande_en_controle(): void
    {
        $ref = $this->commande(fn (Transaction $tx) => $this->reponse($tx, 'SUCCESS', montant: (float) $tx->montant - 1));

        $this->notifier($ref);

        $this->assertTrue(Transaction::first()->enControle());
        $this->assertSame(0, Billet::count());
    }

    public function test_la_reponse_d_une_autre_operation_ne_confirme_rien(): void
    {
        $ref = $this->commande(fn (Transaction $tx) => [...$this->reponse($tx, 'SUCCESS'), 'originatingTransactionId' => 'AUTRE-REF']);

        $this->notifier($ref);

        $tx = Transaction::first();
        $this->assertSame(TransactionStatut::PAIEMENT_EN_COURS, $tx->statut);
        $this->assertSame(0, Billet::count());
    }

    public function test_un_transfert_b2c_ne_confirme_rien(): void
    {
        $ref = $this->commande(fn (Transaction $tx) => [...$this->reponse($tx, 'SUCCESS'), 'transaction_type' => 'B2C | Transfert']);

        $this->notifier($ref);

        $this->assertSame(TransactionStatut::PAIEMENT_EN_COURS, Transaction::first()->statut);
        $this->assertSame(0, Billet::count());
    }

    /** @param callable(Transaction): array $lookup */
    private function commande(callable $lookup): string
    {
        config(['kimia.payments.maishapay' => [
            'url' => 'https://marchand.test/api/collect/v2/store/mobileMoney', 'verify_url' => self::LOOKUP,
            'callback_secret' => null, 'mode' => '1', 'public_key' => 'p', 'secret_key' => 's',
        ]]);
        Http::fake([
            'marchand.test/api/collect/*' => Http::response(['status_code' => 202, 'transactionStatus' => 'PENDING ', 'transactionId' => 12345], 202),
            'marchand.test/api/transaction/*' => fn () => Http::response($lookup(Transaction::firstOrFail())),
        ]);

        $evenement = $this->evenementEnVente();
        $ref = $this->postJson('/api/v1/transactions/initier', $this->achat($evenement, ['passerelle' => 'maishapay']))
            ->assertCreated()->json('transaction.reference');
        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement")->assertOk();

        return $ref;
    }

    /** Callback réel MaishaPay : non signé et sans montant. */
    private function notifier(string $ref, string $statut = 'SUCCESS'): void
    {
        $this->postJson('/api/v1/transactions/callback/maishapay', [
            'originatingTransactionId' => $ref, 'transactionStatus' => $statut, 'transactionId' => 12345,
        ])->assertSuccessful();
    }

    private function reponse(Transaction $tx, string $statut, int $statusCode = 200, ?float $montant = null): array
    {
        $montant ??= (float) $tx->montant;

        return [
            'transaction_type' => 'C2B | Collect',
            'status_code' => $statusCode,
            'transactionStatus' => $statut,
            'transactionId' => 12345,
            'originatingTransactionId' => $tx->reference,
            'order' => [
                'customerFullName' => null,
                'customerPhoneNumber' => '976002329',
                'customerEmailAdress' => null,
                'cost' => ['amount' => $montant, 'frais' => 4, 'total' => $montant + 4, 'currency' => $tx->devise],
            ],
            'paymentChannel' => ['channel' => 'MOBILEMONEY', 'provider' => 'AIRTEL'],
            'created_at' => '09-12-2026 12:41',
            'updated_at' => '09-12-2026 12:43',
        ];
    }
}
