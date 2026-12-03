<?php

namespace Tests\Feature;

use App\Enums\BilletStatut;
use App\Enums\EvenementStatut;
use App\Models\Billet;
use App\Models\Evenement;
use App\Models\Scan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScanTest extends TestCase
{
    use RefreshDatabase;

    private function billet(Evenement $evenement, int $quantite = 3): Billet
    {
        return Billet::factory()->create([
            'evenement_id' => $evenement->id,
            'type_billet_id' => $evenement->tarifs->first()->type_billet_id,
            'quantite' => $quantite,
            'quantite_fictif' => $quantite,
        ]);
    }

    public function test_consommation_partielle_puis_totale(): void
    {
        $evenement = $this->evenementEnVente();
        $controleur = $evenement->scanneur->user;
        $billet = $this->billet($evenement, 3);

        $this->actingAs($controleur)->postJson(route('scanneur.processScan'), ['code' => $billet->code_billet, 'quantite' => 2])
            ->assertOk()->assertJson(['valid' => true, 'billet' => ['restant' => 1]]);

        $this->actingAs($controleur)->postJson(route('scanneur.processScan'), ['code' => strtolower($billet->code_billet), 'quantite' => 1])
            ->assertOk()->assertJson(['valid' => true, 'billet' => ['restant' => 0]]);

        $this->assertSame(BilletStatut::UTILISE, $billet->fresh()->statut);

        $this->actingAs($controleur)->postJson(route('scanneur.processScan'), ['code' => $billet->code_billet, 'quantite' => 1])
            ->assertOk()->assertJson(['valid' => false, 'status' => 'deja_utilise']);

        $this->assertSame(2, Scan::where('resultat', 'accepte')->count());
        $this->assertSame(1, Scan::where('resultat', 'refuse')->count());
    }

    public function test_impossible_de_consommer_plus_que_le_restant(): void
    {
        $evenement = $this->evenementEnVente();
        $billet = $this->billet($evenement, 2);

        $this->actingAs($evenement->scanneur->user)->postJson(route('scanneur.processScan'), ['code' => $billet->code_billet, 'quantite' => 5])
            ->assertOk()->assertJson(['valid' => false, 'status' => 'quantite_insuffisante']);

        $this->assertSame(2, $billet->fresh()->quantite_fictif);
    }

    public function test_quantite_invalide_rejetee(): void
    {
        $evenement = $this->evenementEnVente();
        $billet = $this->billet($evenement);

        $this->actingAs($evenement->scanneur->user)->postJson(route('scanneur.processScan'), ['code' => $billet->code_billet, 'quantite' => -3])->assertStatus(422);
        $this->actingAs($evenement->scanneur->user)->postJson(route('scanneur.processScan'), ['code' => $billet->code_billet, 'quantite' => 'abc'])->assertStatus(422);
        $this->assertSame(3, $billet->fresh()->quantite_fictif);
    }

    public function test_un_controleur_ne_peut_pas_scanner_un_autre_evenement(): void
    {
        $a = $this->evenementEnVente();
        $b = $this->evenementEnVente();
        $billetB = $this->billet($b);

        $this->actingAs($a->scanneur->user)->postJson(route('scanneur.processScan'), ['code' => $billetB->code_billet, 'quantite' => 1])
            ->assertJson(['valid' => false, 'status' => 'autre_evenement']);
        $this->assertSame(3, $billetB->fresh()->quantite_fictif);
    }

    public function test_billet_annule_refuse(): void
    {
        $evenement = $this->evenementEnVente();
        $billet = $this->billet($evenement);
        $billet->update(['statut' => BilletStatut::ANNULE]);

        $this->actingAs($evenement->scanneur->user)->postJson(route('scanneur.previewScanne'), ['code' => $billet->code_billet])
            ->assertJson(['valid' => false, 'status' => 'annule']);
    }

    public function test_scan_desactive_si_evenement_archive_mais_autorise_si_suspendu(): void
    {
        $evenement = $this->evenementEnVente();
        $billet = $this->billet($evenement);

        $evenement->update(['statut' => EvenementStatut::SUSPENDU]);
        $this->actingAs($evenement->scanneur->user)->postJson(route('scanneur.processScan'), ['code' => $billet->code_billet, 'quantite' => 1])
            ->assertJson(['valid' => true]);

        $evenement->update(['statut' => EvenementStatut::ARCHIVE]);
        $this->actingAs($evenement->scanneur->user)->postJson(route('scanneur.processScan'), ['code' => $billet->code_billet, 'quantite' => 1])
            ->assertJson(['valid' => false, 'status' => 'evenement_ferme']);
    }

    public function test_code_inconnu(): void
    {
        $evenement = $this->evenementEnVente();

        $this->actingAs($evenement->scanneur->user)->postJson(route('scanneur.processScan'), ['code' => 'KT-FAUXCODE0000', 'quantite' => 1])
            ->assertNotFound()->assertJson(['status' => 'inconnu']);
        $this->assertSame(1, Scan::where('motif', 'inconnu')->count());
    }
}
