<?php

namespace Tests\Feature;

use App\Enums\BilletStatut;
use App\Models\Billet;
use App\Models\NotificationCampaign;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Fonctionnalités reprises de la branche dev et branchées sur l'architecture v2 :
 * annulation de billet, recherche d'organisateur, notifications, mot de passe temporaire.
 */
class FusionDevTest extends TestCase
{
    use RefreshDatabase;

    private function billetPaye(?User $organisateur = null): Billet
    {
        Mail::fake();
        $evenement = $this->evenementEnVente($organisateur, stock: 10);
        $ref = $this->postJson('/api/v1/transactions/initier', $this->achat($evenement))->json('transaction.reference');
        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement");
        $this->postJson('/api/v1/transactions/callback/fake', ['reference' => $ref, 'status' => 'SUCCESS'])->assertOk();

        return Billet::where('evenement_id', $evenement->id)->firstOrFail();
    }

    public function test_l_organisateur_annule_un_billet_et_les_places_reviennent_en_vente(): void
    {
        $orga = $this->organisateur();
        $billet = $this->billetPaye($orga);
        $this->assertSame(8, $billet->evenement->tarifs()->first()->nombre_billet);

        $this->actingAs($orga)->delete(route('billet.destroy', $billet))->assertSessionHas('success');

        $this->assertSame(BilletStatut::ANNULE, $billet->fresh()->statut);
        $this->assertSame(10, $billet->evenement->tarifs()->first()->nombre_billet);
        $this->assertTrue($billet->transaction->events()->where('type', 'billet_annule')->exists());

        // Pas de double restitution
        $this->actingAs($orga)->delete(route('billet.destroy', $billet))->assertSessionHas('error');
        $this->assertSame(10, $billet->evenement->tarifs()->first()->nombre_billet);
    }

    public function test_un_billet_deja_scanne_ou_d_un_autre_organisateur_ne_s_annule_pas(): void
    {
        $orga = $this->organisateur();
        $billet = $this->billetPaye($orga);

        $this->actingAs($this->organisateur())->delete(route('billet.destroy', $billet))->assertForbidden();
        $this->actingAs($this->admin(super: true))->delete(route('billet.destroy', $billet))->assertForbidden();

        $billet->update(['quantite_fictif' => $billet->quantite - 1]);
        $this->actingAs($orga)->delete(route('billet.destroy', $billet))->assertSessionHas('error');
        $this->assertSame(BilletStatut::VALIDE, $billet->fresh()->statut);
    }

    public function test_un_achat_confirme_cree_une_notification_sms(): void
    {
        $billet = $this->billetPaye();

        $campagne = NotificationCampaign::where('source_key', 'purchase-'.$billet->transaction->reference)->first();
        $this->assertNotNull($campagne);
        $this->assertSame(['sms'], $campagne->channels);
        $this->assertSame('+243810000001', $campagne->recipients()->first()->phone);
    }

    public function test_recherche_d_organisateur_par_email(): void
    {
        $admin = $this->admin();
        $orga = $this->organisateur();

        $this->actingAs($admin)->getJson(route('evenements.organisateurLookup', ['email' => '  '.strtoupper($orga->email).' ']))
            ->assertOk()->assertJson(['exists' => true, 'name' => $orga->name]);
        $this->actingAs($admin)->getJson(route('evenements.organisateurLookup', ['email' => 'inconnu@example.com']))
            ->assertOk()->assertJson(['exists' => false]);
        $this->actingAs($admin)->getJson(route('evenements.organisateurLookup', ['email' => $admin->email]))
            ->assertOk()->assertJson(['exists' => false, 'conflict' => true]);

        $this->actingAs($orga)->getJson(route('evenements.organisateurLookup', ['email' => $orga->email]))->assertForbidden();
    }

    public function test_le_super_admin_consulte_les_notifications_sans_pouvoir_en_envoyer(): void
    {
        $super = $this->admin(super: true);

        $this->actingAs($super)->get(route('admin.notifications.index'))->assertOk()->assertDontSee('Nouvelle notification');
        $this->actingAs($super)->post(route('admin.notifications.store'), ['name' => 'X'])->assertForbidden();
        $this->actingAs($this->admin())->get(route('admin.notifications.index'))->assertOk()->assertSee('Nouvelle notification');
        $this->actingAs($this->organisateur())->get(route('admin.notifications.index'))->assertForbidden();
    }

    public function test_un_compte_cree_par_un_admin_doit_changer_son_mot_de_passe(): void
    {
        $this->actingAs($this->admin())->post(route('users.store'), [
            'name' => 'Agent Scan', 'email' => 'agent@kimiaticket.test', 'role' => 'scanneur',
            'password' => 'Provisoire2026', 'password_confirmation' => 'Provisoire2026',
        ])->assertSessionHasNoErrors();

        $agent = User::where('email', 'agent@kimiaticket.test')->first();
        $this->assertTrue($agent->must_change_password);
        $this->actingAs($agent)->get(route('profile.edit'))->assertRedirect(route('password.change'));
        $this->actingAs($agent)->get(route('password.change'))->assertOk()->assertSee('mot de passe temporaire');
    }
}
