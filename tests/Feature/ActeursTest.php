<?php

namespace Tests\Feature;

use App\Enums\EvenementStatut;
use App\Models\Evenement;
use App\Models\TypeBillet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Acteurs du système : super admin (supervision, lecture seule), administrateurs (gestion, attribution),
 * organisateurs (événements qui leur sont attribués).
 */
class ActeursTest extends TestCase
{
    use RefreshDatabase;

    private function donneesEvenement(array $overrides = []): array
    {
        $type = TypeBillet::factory()->create();
        $date = now()->addWeek()->toDateString();

        return array_merge([
            'nom_evenement' => 'Concert attribution', 'type_evenement_nom' => 'Concert', 'adresse' => 'Gombe', 'salle' => 'Salle',
            'date_debut' => $date, 'date_fin' => $date, 'heure_debut' => '19:00', 'heure_fin' => '23:00',
            'ticket_type_id' => [$type->id], 'quantite' => [$type->id => 100], 'prix' => [$type->id => 20000], 'devise' => [$type->id => 'CDF'],
            'nom_artiste' => 'Artiste', 'acroche' => 'Accroche', 'a_propos' => 'Texte', 'photo_affiche' => UploadedFile::fake()->image('a.jpg'), 'publier' => '1',
        ], $overrides);
    }

    public function test_le_super_admin_ne_peut_ni_creer_ni_modifier_un_evenement(): void
    {
        $super = $this->admin(super: true);
        $evenement = $this->evenementEnVente();

        $this->actingAs($super)->get(route('evenements.create'))->assertForbidden();
        $this->actingAs($super)->post(route('evenements.web.store'), $this->donneesEvenement())->assertForbidden();
        $this->actingAs($super)->put(route('evenements.update', $evenement), ['nom' => 'Piraté'])->assertForbidden();
        $this->actingAs($super)->patch(route('evenements.updateStatus', $evenement), ['statut' => 'suspendu'])->assertForbidden();
        $this->actingAs($super)->put(route('evenements.attribuer', $evenement), ['organisateur_mode' => 'existant'])->assertForbidden();
        $this->actingAs($super)->delete(route('evenements.destroy', $evenement))->assertForbidden();

        $this->assertSame(EvenementStatut::OUVERT, $evenement->fresh()->statut);
        $this->assertNotSame('Piraté', $evenement->fresh()->nom);
    }

    public function test_le_super_admin_consulte_tout_y_compris_l_audit(): void
    {
        $super = $this->admin(super: true);
        $evenement = $this->evenementEnVente();

        $this->actingAs($super)->get(route('evenements.index'))->assertOk()->assertSee($evenement->nom);
        $this->actingAs($super)->get(route('evenements.show', $evenement))->assertOk();
        $this->actingAs($super)->get(route('admin.organisateurs.index'))->assertOk();
        $this->actingAs($super)->get(route('admin.audit.index'))->assertOk();
        $this->actingAs($this->admin())->get(route('admin.audit.index'))->assertForbidden();
    }

    public function test_le_super_admin_ne_traite_ni_retraits_ni_transactions(): void
    {
        $super = $this->admin(super: true);
        $retrait = \App\Models\Retrait::create(['organisateur_id' => $this->organisateur()->organisateur->id, 'nom_detenteur' => 'x', 'montant' => 10, 'devise' => 'CDF', 'date' => now(), 'statut' => 'en_attente']);

        $this->actingAs($super)->patch(route('dmd_retrait.updateStatut', $retrait), ['statut' => 'approuve', 'reference_paiement' => 'R'])->assertForbidden();
        $this->actingAs($super)->post(route('type_billet.store'), ['nom_type' => 'X'])->assertForbidden();
        $this->actingAs($super)->post(route('admin.organisateurs.store'), [])->assertForbidden();
    }

    public function test_un_admin_cree_un_evenement_sans_organisateur_puis_l_attribue(): void
    {
        Mail::fake();
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('evenements.web.store'), $this->donneesEvenement(['organisateur_mode' => 'plus_tard']))
            ->assertSessionHasNoErrors()->assertSessionHas('warning');

        $evenement = Evenement::where('nom', 'Concert attribution')->first();
        $this->assertNull($evenement->organisateur_id);
        $this->assertSame(EvenementStatut::BROUILLON, $evenement->statut, 'sans organisateur, la vente ne s\'ouvre pas');
        Mail::assertNothingSent();

        // Ouverture refusée tant que l'événement n'est pas attribué
        $this->actingAs($admin)->patch(route('evenements.updateStatus', $evenement), ['statut' => 'ouvert'])->assertSessionHasErrors('statut');

        // Attribution ultérieure à un nouvel organisateur
        $this->actingAs($admin)->put(route('evenements.attribuer', $evenement), [
            'organisateur_mode' => 'nouveau', 'nom_organisateur' => 'Gombe Events', 'email_organisateur' => 'gombe@kimiaticket.test', 'telephone' => '+243810000000',
        ])->assertSessionHasNoErrors();

        $evenement->refresh();
        $this->assertSame('gombe@kimiaticket.test', $evenement->organisateur->user->email);
        $this->assertNotNull($evenement->organisateur_attribue_le);
        Mail::assertSent(\App\Mail\EnvoiMotDePasseMail::class, fn ($m) => $m->hasTo('gombe@kimiaticket.test'));

        $this->actingAs($admin)->patch(route('evenements.updateStatus', $evenement), ['statut' => 'ouvert'])->assertSessionHasNoErrors();
        $this->assertSame(EvenementStatut::OUVERT, $evenement->fresh()->statut);

        // Nouveau compte : mot de passe temporaire à changer avant tout accès (branche dev)
        $orga = $evenement->organisateur->user;
        $this->assertTrue($orga->must_change_password);
        $this->actingAs($orga)->get(route('event_scanner.index'))->assertRedirect(route('password.change'));
        $orga->forceFill(['password' => bcrypt('Temporaire1'), 'must_change_password' => true])->save();
        $this->actingAs($orga)->put(route('password.update'), [
            'current_password' => 'Temporaire1', 'password' => 'NouveauPass2026', 'password_confirmation' => 'NouveauPass2026',
        ])->assertSessionHasNoErrors();
        $this->assertFalse($orga->fresh()->must_change_password);

        // L'organisateur voit désormais son événement
        $this->actingAs($orga->fresh())->get(route('event_scanner.index'))->assertOk()->assertSee('Concert attribution');
    }

    public function test_un_evenement_non_attribue_ne_se_vend_pas(): void
    {
        $evenement = $this->evenementEnVente();
        $evenement->update(['organisateur_id' => null]);

        $this->postJson('/api/v1/transactions/initier', $this->achat($evenement))->assertStatus(422)->assertJson(['code' => 'sales_closed']);
    }

    public function test_changement_d_organisateur_bloque_apres_des_ventes(): void
    {
        Mail::fake();
        $admin = $this->admin();
        $evenement = $this->evenementEnVente();
        $service = app(\App\Services\TicketPurchaseService::class);
        $tx = $service->initier($this->achat($evenement));
        $service->demarrerPaiement($tx->reference);
        $service->reconcile($tx->fresh());

        $autre = $this->organisateur();
        $this->actingAs($admin)->put(route('evenements.attribuer', $evenement), ['organisateur_mode' => 'existant', 'organisateur_id' => $autre->organisateur->id])
            ->assertSessionHasErrors('organisateur_id');
        $this->assertNotSame($autre->organisateur->id, $evenement->fresh()->organisateur_id);
    }

    public function test_un_organisateur_ne_voit_que_les_evenements_qui_lui_sont_attribues(): void
    {
        $moi = $this->organisateur();
        $mien = $this->evenementEnVente($moi);
        $autre = $this->evenementEnVente();

        $this->actingAs($moi)->get(route('event_scanner.index'))->assertSee($mien->nom)->assertDontSee($autre->nom);
        $this->actingAs($moi)->get(route('evenements.show', $autre))->assertForbidden();
    }
}
