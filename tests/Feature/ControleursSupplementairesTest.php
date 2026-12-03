<?php

namespace Tests\Feature;

use App\Models\Billet;
use App\Models\Scan;
use App\Models\Scanneur;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Contrôleurs supplémentaires : l'organisateur crée d'autres scanneurs pour aller plus vite à l'entrée.
 * Le contrôleur principal créé avec chaque événement reste inchangé.
 */
class ControleursSupplementairesTest extends TestCase
{
    use RefreshDatabase;

    private function controleurDe(User $orga, array $evenements = [], string $email = 'ctrl@kimiaticket.test'): User
    {
        $user = User::factory()->create(['role' => 'scanneur', 'email' => $email]);
        $fiche = Scanneur::create(['user_id' => $user->id, 'organisateur_id' => $orga->organisateur->id]);
        $fiche->evenementsConfies()->sync(collect($evenements)->pluck('id')->all());

        return $user;
    }

    public function test_desactiver_un_organisateur_desactive_ses_controleurs(): void
    {
        $orga = $this->organisateur();
        $evenement = $this->evenementEnVente($orga);
        $ctrl = $this->controleurDe($orga, [$evenement]);

        $this->actingAs($this->admin())->delete(route('admin.organisateurs.destroy', $orga->organisateur))->assertSessionHas('success');

        $this->assertFalse($orga->fresh()->actif);
        $this->assertFalse($ctrl->fresh()->actif);
    }

    // ---------- Organisateur : ses contrôleurs ----------

    public function test_l_organisateur_ajoute_affecte_reinitialise_et_retire_ses_controleurs(): void
    {
        $orga = $this->organisateur();
        $a = $this->evenementEnVente($orga);
        $b = $this->evenementEnVente($orga);

        $this->actingAs($orga)->post(route('controleurs.store'), [
            'name' => 'Jean Contrôle', 'email' => 'Jean@Kimiaticket.test', 'password' => 'Secret123', 'evenements' => [$a->id],
        ])->assertSessionHasNoErrors();

        $ctrl = User::where('email', 'jean@kimiaticket.test')->firstOrFail();
        $fiche = $ctrl->scanneur;
        $this->assertSame('scanneur', $ctrl->role);
        $this->assertTrue($ctrl->must_change_password);
        $this->assertSame($orga->organisateur->id, $fiche->organisateur_id);
        $this->assertEquals([$a->id], $fiche->evenementsConfies()->pluck('evenements.id')->all());

        $this->actingAs($orga)->put(route('controleurs.update', $fiche), ['name' => 'Jean', 'email' => $ctrl->email, 'evenements' => [$a->id, $b->id], 'actif' => 1])
            ->assertSessionHasNoErrors();
        $this->assertCount(2, $fiche->evenementsConfies()->get());

        $this->actingAs($orga)->post(route('controleurs.reinitialiser', $fiche))->assertSessionHas('controleur_code');
        $this->assertTrue($ctrl->fresh()->must_change_password);

        $this->actingAs($orga)->get(route('controleurs.index'))->assertOk()->assertSee('Jean');

        $this->actingAs($orga)->delete(route('controleurs.destroy', $fiche))->assertSessionHas('success');
        $this->assertDatabaseMissing('users', ['id' => $ctrl->id]);
    }

    public function test_un_organisateur_ne_touche_ni_aux_controleurs_ni_aux_evenements_d_un_autre(): void
    {
        $orga = $this->organisateur();
        $autre = $this->organisateur();
        $evenementAutre = $this->evenementEnVente($autre);
        $ctrlAutre = $this->controleurDe($autre, [$evenementAutre]);

        $this->actingAs($orga)->get(route('controleurs.index'))->assertOk()->assertDontSee($ctrlAutre->email);
        $this->actingAs($orga)->put(route('controleurs.update', $ctrlAutre->scanneur), ['name' => 'x', 'email' => $ctrlAutre->email])->assertForbidden();
        $this->actingAs($orga)->post(route('controleurs.reinitialiser', $ctrlAutre->scanneur))->assertForbidden();
        $this->actingAs($orga)->delete(route('controleurs.destroy', $ctrlAutre->scanneur))->assertForbidden();

        // Il ne peut pas confier à ses contrôleurs l'événement d'un autre organisateur
        $this->actingAs($orga)->post(route('controleurs.store'), [
            'name' => 'Intrus', 'email' => 'intrus@kimiaticket.test', 'password' => 'Secret123', 'evenements' => [$evenementAutre->id],
        ])->assertSessionHasErrors('evenements.0');
    }

    public function test_un_controleur_qui_a_scanne_est_desactive_et_non_supprime(): void
    {
        $orga = $this->organisateur();
        $evenement = $this->evenementEnVente($orga);
        $ctrl = $this->controleurDe($orga, [$evenement]);
        Scan::create(['evenement_id' => $evenement->id, 'user_id' => $ctrl->id, 'code_scanne' => 'KT-X', 'quantite' => 1, 'resultat' => 'refuse', 'created_at' => now()]);

        $this->actingAs($orga)->delete(route('controleurs.destroy', $ctrl->scanneur))->assertSessionHas('success');

        $this->assertFalse($ctrl->fresh()->actif);
        $this->assertCount(0, $ctrl->scanneur->evenementsConfies()->get());
    }

    // ---------- Scan : uniquement côté organisateur ----------

    public function test_plusieurs_controleurs_scannent_le_meme_evenement(): void
    {
        Mail::fake();
        $orga = $this->organisateur();
        $evenement = $this->evenementEnVente($orga);
        $ref = $this->postJson('/api/v1/transactions/initier', $this->achat($evenement))->json('transaction.reference');
        $this->postJson("/api/v1/transactions/{$ref}/valider-paiement");
        $this->postJson('/api/v1/transactions/callback/fake', ['reference' => $ref, 'status' => 'SUCCESS'])->assertOk();
        $code = Billet::where('evenement_id', $evenement->id)->value('code_billet');

        // Contrôleur non affecté : refusé
        $ctrl = $this->controleurDe($orga, [], 'renfort@kimiaticket.test');
        $this->actingAs($ctrl)->postJson(route('scanneur.processScan'), ['code' => $code, 'quantite' => 1])->assertJson(['valid' => false]);

        // Une fois affecté : il scanne, en plus du contrôleur principal qui garde son accès
        $ctrl->scanneur->evenementsConfies()->attach($evenement);
        $this->actingAs($ctrl->fresh())->postJson(route('scanneur.processScan'), ['code' => $code, 'quantite' => 1])->assertJson(['valid' => true]);
        $principal = $evenement->scanneur->user;
        $this->actingAs($principal)->postJson(route('scanneur.processScan'), ['code' => $code, 'quantite' => 1])->assertJson(['valid' => true]);
    }

    public function test_le_controleur_principal_reste_hors_de_la_page_et_intouchable(): void
    {
        $orga = $this->organisateur();
        $evenement = $this->evenementEnVente($orga);
        $principal = $evenement->scanneur;
        $principal->update(['organisateur_id' => $orga->organisateur->id]);

        $this->actingAs($orga)->get(route('controleurs.index'))->assertOk()->assertDontSee($principal->user->email);
        $this->actingAs($orga)->delete(route('controleurs.destroy', $principal))->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $principal->user_id]);
    }

    public function test_seul_l_organisateur_accede_a_la_page(): void
    {
        $this->actingAs($this->admin())->get(route('controleurs.index'))->assertForbidden();
        $this->actingAs($this->admin(super: true))->get(route('controleurs.index'))->assertForbidden();
        $this->actingAs($this->organisateur())->get(route('controleurs.index'))->assertOk()->assertSee('Mes contrôleurs');
    }
}
