<?php

namespace Tests\Feature\Paiement;

use App\Enums\BilletStatut;
use App\Enums\RetraitStatut;
use App\Enums\TransactionStatut;
use App\Http\Controllers\Web\Admin\TransactionController;
use App\Models\Billet;
use App\Models\Evenement;
use App\Models\Retrait;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AnnulationBilletService;
use App\Services\OrganisateurBalanceService;
use App\Services\ScanService;
use App\Services\TicketPurchaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Failles relevées à l'audit de décembre 2026 : paiement FlexPay réutilisé, remboursements et retraits. */
class SecuritePaiementTest extends TestCase
{
    use RefreshDatabase;

    // ------------------------------------------------------------------ FlexPay

    public function test_un_paiement_flexpay_ne_valide_pas_une_commande_jamais_lancee(): void
    {
        $evenement = $this->evenementEnVente();
        $payee = $this->commandeFlexPay($evenement);
        $this->flexPay(['ORD-1' => ['reference' => $payee, 'status' => '0', 'amount' => 20000, 'currency' => 'CDF']]);
        $this->postJson("/api/v1/transactions/{$payee}/valider-paiement")->assertOk();
        $this->callbackFlexPay($payee, 'ORD-1')->assertOk();
        $this->assertTrue($this->tx($payee)->isPaid());

        $gratuite = $this->commandeFlexPay($evenement);
        $this->callbackFlexPay($gratuite, 'ORD-1');

        $this->assertFalse($this->tx($gratuite)->isPaid());
        $this->assertNull($this->tx($gratuite)->provider_reference);
        $this->assertSame(1, Billet::count());
    }

    public function test_initiation_incertaine_l_order_number_du_callback_doit_etre_rattache_par_flexpay(): void
    {
        $evenement = $this->evenementEnVente();
        $ref = $this->commandeFlexPay($evenement);
        $this->flexPay([
            'ORD-AUTRE' => ['reference' => 'CMD-AUTRE', 'status' => '0', 'amount' => 20000, 'currency' => 'CDF'],
            'ORD-ANONYME' => ['status' => '0', 'amount' => 20000, 'currency' => 'CDF'],
            'ORD-BON' => ['reference' => $ref, 'status' => '0', 'amount' => 20000, 'currency' => 'CDF'],
        ], initiation: Http::response([], 500));
        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement")->assertStatus(202);

        foreach (['ORD-AUTRE', 'ORD-ANONYME'] as $refuse) {
            $this->callbackFlexPay($ref, $refuse);
            $this->assertFalse($this->tx($ref)->isPaid(), $refuse);
        }
        $this->assertSame(2, $this->tx($ref)->events()->where('type', 'order_number_rejected')->count());

        // Le vrai paiement de cette commande reste confirmé.
        $this->callbackFlexPay($ref, 'ORD-BON')->assertOk();
        $this->assertTrue($this->tx($ref)->isPaid());
    }

    public function test_un_order_number_deja_utilise_met_la_commande_en_controle(): void
    {
        $evenement = $this->evenementEnVente();
        $this->flexPay(['ORD-1' => ['status' => '0', 'amount' => 20000, 'currency' => 'CDF']]);
        [$a, $b] = [$this->commandeFlexPay($evenement), $this->commandeFlexPay($evenement)];
        foreach ([$a, $b] as $ref) {
            $this->postJson("/api/v1/transactions/{$ref}/valider-paiement")->assertOk();
            $this->callbackFlexPay($ref, 'ORD-1');
        }

        $this->assertTrue($this->tx($a)->isPaid());
        $this->assertTrue($this->tx($b)->enControle());
        $this->assertSame(1, Billet::count());
    }

    // ------------------------------------------------------------------ Annulation et remboursement

    public function test_un_billet_annule_n_est_plus_retirable_mais_reste_remboursable(): void
    {
        $orga = $this->organisateur();
        $evenement = $this->evenementEnVente($orga, stock: 10);
        $tx = $this->vendre($evenement);

        $this->actingAs($orga)->delete(route('billet.destroy', $tx->billet))->assertSessionHas('success');
        $solde = $this->solde($orga);
        $this->assertSame(20000.0, $solde['a_rembourser']);
        $this->assertSame(0.0, $solde['disponible']);
        $this->actingAs($orga)->post(route('retraits.store'), ['nom_detenteur' => 'A', 'montant' => 20000, 'devise' => 'CDF'])->assertSessionHasErrors('montant');

        $this->rembourser($tx)->assertSessionHas('success');
        $this->assertSame(TransactionStatut::REMBOURSE, $tx->fresh()->statut);
        $this->assertSame(10, $evenement->tarifs()->first()->nombre_billet); // pas de seconde remise en vente
        $this->assertSame(0.0, $this->solde($orga)['a_rembourser']);
    }

    public function test_deux_remboursements_simultanes_ne_restituent_les_places_qu_une_fois(): void
    {
        $evenement = $this->evenementEnVente(stock: 10);
        $tx = $this->vendre($evenement);
        $admin = $this->admin();

        // Deux requêtes qui ont chacune lu la commande « payée » avant la première écriture.
        $lectures = [Transaction::with('billet')->find($tx->id), Transaction::with('billet')->find($tx->id)];
        foreach ($lectures as $lecture) {
            $requete = Request::create('/', 'POST', $this->donneesRemboursement($tx));
            $requete->setUserResolver(fn () => $admin);
            app(TransactionController::class)->markAsRefunded($requete, $lecture);
        }

        $this->assertSame(10, $evenement->tarifs()->first()->nombre_billet);
        $this->assertSame(1, $tx->events()->where('type', 'refunded')->count());
    }

    public function test_un_billet_scanne_entre_temps_n_est_ni_annule_ni_rembourse(): void
    {
        $evenement = $this->evenementEnVente(stock: 10);
        $tx = $this->vendre($evenement);
        $perime = Billet::find($tx->billet_id);
        app(ScanService::class)->consume($this->admin(), $perime->code_billet, 1, $evenement->id);

        $this->assertFalse(app(AnnulationBilletService::class)->annuler($perime));
        $this->rembourser($tx)->assertSessionHas('error');

        $this->assertSame(BilletStatut::VALIDE, $perime->fresh()->statut);
        $this->assertTrue($tx->fresh()->isPaid());
        $this->assertSame(8, $evenement->tarifs()->first()->nombre_billet);
    }

    // ------------------------------------------------------------------ Retraits

    public function test_un_retrait_n_est_pas_approuve_si_la_vente_a_ete_remboursee(): void
    {
        $orga = $this->organisateur();
        $tx = $this->vendre($this->evenementEnVente($orga));
        $retrait = $this->demanderRetrait($orga, 20000);
        $this->rembourser($tx)->assertSessionHas('success');

        $this->traiter($retrait, ['statut' => 'approuve', 'reference_paiement' => 'V1'])->assertSessionHas('error');
        $this->assertSame(RetraitStatut::EN_ATTENTE, $retrait->fresh()->statut);

        // Le refus reste possible.
        $this->traiter($retrait, ['statut' => 'refuse', 'motif_refus' => 'Vente remboursée'])->assertSessionHas('success');
    }

    public function test_plusieurs_demandes_en_attente_couvertes_par_le_solde_sont_approuvables(): void
    {
        $orga = $this->organisateur();
        $this->vendre($this->evenementEnVente($orga));

        foreach ([$this->demanderRetrait($orga, 12000), $this->demanderRetrait($orga, 8000)] as $retrait) {
            $this->traiter($retrait, ['statut' => 'approuve', 'reference_paiement' => 'V'])->assertSessionHas('success');
        }
        $this->assertSame(0.0, $this->solde($orga)['solde']);
    }

    public function test_un_remboursement_apres_versement_laisse_un_solde_negatif_visible(): void
    {
        $orga = $this->organisateur();
        $tx = $this->vendre($this->evenementEnVente($orga));
        $this->traiter($this->demanderRetrait($orga, 20000), ['statut' => 'approuve', 'reference_paiement' => 'V'])->assertSessionHas('success');
        $this->rembourser($tx)->assertSessionHas('success');

        $this->assertSame(-20000.0, $this->solde($orga)['solde']);
        $this->assertSame(0.0, $this->solde($orga)['disponible']);
        $this->actingAs($orga)->get(route('retrait.index'))->assertOk()->assertSee('Solde négatif');
    }

    // ------------------------------------------------------------------ Outils

    private function flexPay(array $paiements, mixed $initiation = null): void
    {
        $reponses = ['flexpay.test/pay' => $initiation ?? Http::response(['code' => '0', 'orderNumber' => 'ORD-1'])];
        foreach ($paiements as $numero => $etat) {
            $reponses["flexpay.test/check/{$numero}"] = Http::response(['code' => '0', 'transaction' => $etat]);
        }
        Http::fake($reponses);
    }

    private function commandeFlexPay(Evenement $evenement): string
    {
        Mail::fake();
        config(['kimia.payments.flexpay' => ['merchant' => 'M', 'token' => 'T', 'payment_url' => 'https://flexpay.test/pay', 'check_url' => 'https://flexpay.test/check', 'callback_secret' => null]]);

        return $this->postJson('/api/v1/transactions/initier', $this->achat($evenement, ['passerelle' => 'flexpay']))
            ->assertCreated()->json('transaction.reference');
    }

    private function callbackFlexPay(string $reference, string $orderNumber): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/transactions/callback/flexpay', ['code' => '0', 'reference' => $reference, 'orderNumber' => $orderNumber]);
    }

    private function tx(string $reference): Transaction
    {
        return Transaction::where('reference', $reference)->firstOrFail();
    }

    private function vendre(Evenement $evenement): Transaction
    {
        Mail::fake();
        $service = app(TicketPurchaseService::class);
        $tx = $service->initier($this->achat($evenement));
        $service->demarrerPaiement($tx->reference);

        return $service->reconcile($tx->fresh(), 'test');
    }

    private function donneesRemboursement(Transaction $tx): array
    {
        return ['refund_reference' => 'R', 'refund_reason' => 'Test', 'confirmation' => $tx->reference, 'remettre_en_vente' => '1'];
    }

    private function rembourser(Transaction $tx): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin())->post(route('transactions.refund', $tx), $this->donneesRemboursement($tx));
    }

    private function demanderRetrait(User $orga, int $montant): Retrait
    {
        $this->actingAs($orga)->post(route('retraits.store'), ['nom_detenteur' => 'A', 'montant' => $montant, 'devise' => 'CDF'])->assertSessionHasNoErrors();

        return Retrait::latest('id')->firstOrFail();
    }

    private function traiter(Retrait $retrait, array $donnees): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin())->patch(route('dmd_retrait.updateStatut', $retrait), $donnees);
    }

    private function solde(User $orga): array
    {
        return app(OrganisateurBalanceService::class)->forOrganisateur($orga->organisateur)['CDF'];
    }
}
