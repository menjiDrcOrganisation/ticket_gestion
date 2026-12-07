<?php

namespace Tests\Feature;

use App\Enums\BilletStatut;
use App\Enums\EvenementStatut;
use App\Enums\RetraitStatut;
use App\Enums\TransactionStatut;
use App\Models\Evenement;
use App\Models\Retrait;
use App\Models\Transaction;
use App\Services\DashboardMetricsService;
use App\Services\TicketPurchaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class LifecycleAndFinanceTest extends TestCase
{
    use RefreshDatabase;

    private function vendre(Evenement $evenement, int $qte = 2, string $numero = '+243810000001'): Transaction
    {
        Mail::fake();
        $service = app(TicketPurchaseService::class);
        $tx = $service->initier($this->achat($evenement, ['nombre_reel' => $qte, 'numero_client' => $numero]));
        $service->demarrerPaiement($tx->reference);

        return $service->reconcile($tx->fresh(), 'test');
    }

    public function test_suspendre_puis_rouvrir_sans_perte_de_donnees(): void
    {
        $orga = $this->organisateur();
        $evenement = $this->evenementEnVente($orga);
        $tx = $this->vendre($evenement);

        $this->actingAs($orga)->patch(route('evenements.updateStatus', $evenement), ['statut' => 'suspendu', 'motif' => 'Changement de salle'])->assertSessionHasNoErrors();
        $this->assertSame(EvenementStatut::SUSPENDU, $evenement->fresh()->statut);
        $this->postJson('/api/v1/transactions/initier', $this->achat($evenement))->assertStatus(422);
        $this->assertSame(BilletStatut::VALIDE, $tx->billet->fresh()->statut);

        $this->actingAs($orga)->patch(route('evenements.updateStatus', $evenement), ['statut' => 'ouvert'])->assertSessionHasNoErrors();
        $this->assertSame(EvenementStatut::OUVERT, $evenement->fresh()->statut);
        $this->postJson('/api/v1/transactions/initier', $this->achat($evenement))->assertCreated();
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Evenement', 'entity_id' => $evenement->id, 'action' => 'status_change']);
    }

    public function test_un_organisateur_ne_peut_ni_fermer_ni_archiver(): void
    {
        $orga = $this->organisateur();
        $evenement = $this->evenementEnVente($orga);

        $this->actingAs($orga)->patch(route('evenements.updateStatus', $evenement), ['statut' => 'ferme'])->assertSessionHasErrors('statut');
        $this->assertSame(EvenementStatut::OUVERT, $evenement->fresh()->statut);
    }

    public function test_transitions_interdites(): void
    {
        $admin = $this->admin();
        $evenement = $this->evenementEnVente(statut: EvenementStatut::FERME);

        $this->actingAs($admin)->patch(route('evenements.updateStatus', $evenement), ['statut' => 'ouvert'])->assertSessionHasErrors('statut');
        $this->actingAs($admin)->patch(route('evenements.updateStatus', $evenement), ['statut' => 'archive'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->patch(route('evenements.updateStatus', $evenement), ['statut' => 'ouvert'])->assertSessionHasErrors('statut');
    }

    public function test_un_evenement_avec_ventes_ne_peut_pas_etre_supprime(): void
    {
        $evenement = $this->evenementEnVente();
        $this->vendre($evenement);

        $this->actingAs($this->admin())->delete(route('evenements.destroy', $evenement))->assertSessionHas('error');
        $this->assertNotSoftDeleted($evenement);
    }

    public function test_creation_d_evenement_par_l_admin_avec_organisateur_existant(): void
    {
        Mail::fake();
        $orga = $this->organisateur();
        $type = \App\Models\TypeBillet::factory()->create();

        $this->actingAs($this->admin())->post(route('evenements.web.store'), [
            'nom_evenement' => 'Concert test', 'type_evenement_nom' => 'Concert', 'organisateur_id' => $orga->organisateur->id,
            'adresse' => 'Gombe', 'salle' => 'Salle', 'date_debut' => now()->addWeek()->toDateString(), 'date_fin' => now()->addWeek()->toDateString(),
            'heure_debut' => '19:00', 'heure_fin' => '23:00', 'ticket_type_id' => [$type->id], 'quantite' => [$type->id => 100],
            'prix' => [$type->id => 20000], 'devise' => [$type->id => 'CDF'], 'nom_artiste' => 'Artiste', 'acroche' => 'Accroche',
            'a_propos' => 'Texte', 'photo_affiche' => \Illuminate\Http\UploadedFile::fake()->image('a.jpg'), 'publier' => '1',
        ])->assertSessionHasNoErrors();

        $evenement = Evenement::where('nom', 'Concert test')->first();
        $this->assertSame($orga->organisateur->id, $evenement->organisateur_id);
        $this->assertSame(EvenementStatut::OUVERT, $evenement->statut);
        $this->assertSame(100, $evenement->tarifs->first()->quantite_initiale);
        $this->assertStringEndsWith('@'.config('kimia.scanner_email_domain'), $evenement->scanneur->user->email);
        // Organisateur existant : pas de nouveau mot de passe, mail « événement créé » (branche dev)
        Mail::assertSent(\App\Mail\EvenementCreeMail::class, fn ($m) => $m->hasTo($orga->email));
        Mail::assertNotSent(\App\Mail\EnvoiMotDePasseMail::class);
    }

    public function test_remboursement_trace_et_billet_annule(): void
    {
        $admin = $this->admin();
        $evenement = $this->evenementEnVente(stock: 10);
        $tx = $this->vendre($evenement, 2);

        $this->actingAs($admin)->post(route('transactions.refund', $tx), ['refund_reference' => 'MP-123', 'refund_reason' => 'Annulation', 'confirmation' => 'mauvaise'])
            ->assertSessionHasErrors('confirmation');

        $this->actingAs($admin)->post(route('transactions.refund', $tx), ['refund_reference' => 'MP-123', 'refund_reason' => 'Annulation', 'confirmation' => $tx->reference, 'remettre_en_vente' => '1'])
            ->assertSessionHas('success');

        $tx->refresh();
        $this->assertSame(TransactionStatut::REMBOURSE, $tx->statut);
        $this->assertSame($admin->id, $tx->refunded_by);
        $this->assertSame(BilletStatut::ANNULE, $tx->billet->statut);
        $this->assertSame(10, $evenement->tarifs()->first()->nombre_billet);
        $this->assertTrue($tx->events()->where('type', 'refunded')->exists());
    }

    public function test_retrait_limite_au_solde_et_statut_force_en_attente(): void
    {
        $orga = $this->organisateur();
        $evenement = $this->evenementEnVente($orga, prix: 10000);
        $this->vendre($evenement, 3); // 30 000 FC encaissés

        $this->actingAs($orga)->post(route('retraits.store'), ['nom_detenteur' => 'Moi', 'montant' => 50000, 'devise' => 'CDF'])->assertSessionHasErrors('montant');

        $autre = $this->organisateur();
        $this->actingAs($orga)->post(route('retraits.store'), [
            'nom_detenteur' => 'Moi', 'montant' => 20000, 'devise' => 'CDF',
            'statut' => 'approuve', 'organisateur_id' => $autre->organisateur->id, // champs injectés : ignorés
        ])->assertSessionHasNoErrors();

        $retrait = Retrait::first();
        $this->assertSame($orga->organisateur->id, $retrait->organisateur_id);
        $this->assertSame(RetraitStatut::EN_ATTENTE, $retrait->statut);

        // Le solde restant tient compte de la demande en attente
        $this->actingAs($orga)->post(route('retraits.store'), ['nom_detenteur' => 'Moi', 'montant' => 15000, 'devise' => 'CDF'])->assertSessionHasErrors('montant');
        // Rien n'est disponible en USD
        $this->actingAs($orga)->post(route('retraits.store'), ['nom_detenteur' => 'Moi', 'montant' => 1, 'devise' => 'USD'])->assertSessionHasErrors('montant');

        $this->actingAs($this->admin())->patch(route('dmd_retrait.updateStatut', $retrait), ['statut' => 'approuve'])->assertSessionHasErrors('reference_paiement');
        $this->actingAs($this->admin())->patch(route('dmd_retrait.updateStatut', $retrait), ['statut' => 'approuve', 'reference_paiement' => 'VIR-1'])->assertSessionHas('success');
        $this->assertSame(RetraitStatut::APPROUVE, $retrait->fresh()->statut);
    }

    public function test_le_dashboard_date_les_ventes_au_paiement_et_separe_les_devises(): void
    {
        $cdf = $this->evenementEnVente(prix: 10000);
        $usd = $this->evenementEnVente(prix: 10, devise: 'USD');

        $ancienne = $this->vendre($cdf, 1);
        $ancienne->update(['paid_at' => now()->subDays(60)]); // commande payée il y a 60 jours
        $this->vendre($cdf, 2);
        $this->vendre($usd, 3, '+243810000002');
        // commande créée aujourd'hui mais jamais payée
        app(TicketPurchaseService::class)->initier($this->achat($cdf, ['nombre_reel' => 5]));

        $k = app(DashboardMetricsService::class)->adminData(30)['kpis'];

        $this->assertSame(20000.0, $k['caCDF']);
        $this->assertSame(30.0, $k['caUSD']);
        $this->assertSame(5, $k['billetsVendus']);
    }

    public function test_le_tableau_de_bord_filtre_les_indicateurs_commerciaux_par_evenement(): void
    {
        $cdf = $this->evenementEnVente(prix: 10000);
        $usd = $this->evenementEnVente(prix: 10, devise: 'USD');
        $transaction = $this->vendre($cdf, 2);
        $this->vendre($usd, 3, '+243810000002');

        $data = app(DashboardMetricsService::class)->adminData(30, $cdf->id);

        $this->assertSame(20000.0, $data['kpis']['caCDF']);
        $this->assertSame(0.0, $data['kpis']['caUSD']);
        $this->assertSame(2, $data['kpis']['billetsVendus']);
        $this->assertSame([$cdf->id], $data['lists']['topEvenements']->pluck('evenement_id')->map(fn ($id) => (int) $id)->unique()->values()->all());
        $this->assertSame('MaishaPay', (new Transaction(['gateway' => 'maishapay']))->gatewayLabel());
        $this->assertSame('FlexPay', (new Transaction(['gateway' => 'flexpay']))->gatewayLabel());

        $this->actingAs($this->admin())
            ->get(route('dashboard.admin.viewDash', ['evenement_id' => $cdf->id, 'days' => 30]))
            ->assertOk()
            ->assertSee($cdf->nom)
            ->assertSee('value="'.$cdf->id.'" selected', false);

        $this->actingAs($this->admin())
            ->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('M-Pesa')
            ->assertSee('Simulation')
            ->assertSee('Fournisseur de paiement');
    }

    public function test_les_variations_comparent_des_periodes_exclusives_de_sept_et_trente_jours(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 12:00:00'));
        $evenement = $this->evenementEnVente(stock: 100);

        $ventesPrecedentes30 = $this->vendre($evenement, 4);
        $ventesPrecedentes30->update(['paid_at' => Carbon::parse('2026-10-20 12:00:00')]);
        $borne30 = $this->vendre($evenement, 1);
        $borne30->update(['paid_at' => Carbon::parse('2026-11-08 00:00:00')]);
        $ventesPrecedentes7 = $this->vendre($evenement, 2);
        $ventesPrecedentes7->update(['paid_at' => Carbon::parse('2026-11-30 12:00:00')]);
        $borne7 = $this->vendre($evenement, 3);
        $borne7->update(['paid_at' => Carbon::parse('2026-12-01 00:00:00')]);
        $ventesCourantes = $this->vendre($evenement, 5);
        $ventesCourantes->update(['paid_at' => Carbon::parse('2026-12-05 12:00:00')]);

        $metrics = app(DashboardMetricsService::class);

        $metrics7Jours = $metrics->adminData(7)['kpis'];
        $metrics30Jours = $metrics->adminData(30)['kpis'];

        $this->assertSame(300.0, $metrics7Jours['billetsVariation']);
        $this->assertSame(300.0, $metrics7Jours['caCDFVariation']);
        $this->assertSame(175.0, $metrics30Jours['billetsVariation']);
        $this->assertSame(175.0, $metrics30Jours['caCDFVariation']);
    }

    public function test_une_variation_sans_base_precedente_est_expliquee_dans_le_tableau_de_bord(): void
    {
        $evenement = $this->evenementEnVente();
        $this->vendre($evenement, 1);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('dashboard.admin.viewDash', ['days' => 7]))
            ->assertOk()
            ->assertSee('Variation non calculable : base précédente nulle');
    }
}
