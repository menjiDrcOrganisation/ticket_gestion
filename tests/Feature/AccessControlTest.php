<?php

namespace Tests\Feature;

use App\Enums\EvenementStatut;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    public static function adminPages(): array
    {
        return [['/dashboard/admin'], ['/evenements'], ['/evenements/create'], ['/admin/transactions'], ['/user'], ['/admin/organisateurs'], ['/demande-retrait'], ['/portefeuilles'], ['/type_billet'], ['/type_evenements'], ['/dmd_events']];
    }

    #[DataProvider('adminPages')]
    public function test_les_invites_sont_rediriges_vers_la_connexion(string $url): void
    {
        $this->get($url)->assertRedirect(route('login'));
    }

    #[DataProvider('adminPages')]
    public function test_un_organisateur_ne_peut_pas_acceder_a_l_administration(string $url): void
    {
        $this->actingAs($this->organisateur())->get($url)->assertForbidden();
    }

    #[DataProvider('adminPages')]
    public function test_un_controleur_ne_peut_pas_acceder_a_l_administration(string $url): void
    {
        $scanneur = User::factory()->create(['role' => 'scanneur']);
        $scanneur->scanneur()->create();

        $this->actingAs($scanneur)->get($url)->assertForbidden();
    }

    public function test_un_controleur_ne_voit_pas_l_espace_organisateur(): void
    {
        $scanneur = User::factory()->create(['role' => 'scanneur']);

        $this->actingAs($scanneur)->get('/dashboard/organisateur')->assertForbidden();
        $this->actingAs($scanneur)->get('/retrait')->assertForbidden();
    }

    public function test_l_inscription_publique_est_fermee(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'x', 'email' => 'x@x.cd', 'password' => 'password', 'password_confirmation' => 'password'])->assertNotFound();
    }

    public function test_la_creation_d_evenement_par_api_exige_un_jeton_admin(): void
    {
        $this->postJson('/api/v1/evenements', [])->assertUnauthorized();

        $orga = $this->organisateur();
        $this->actingAs($orga, 'sanctum')->postJson('/api/v1/evenements', [])->assertForbidden();
    }

    public function test_un_compte_desactive_ne_peut_pas_se_connecter(): void
    {
        $user = User::factory()->create(['actif' => false]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_connexion_redirige_selon_le_role(): void
    {
        $admin = $this->admin();
        $this->post('/login', ['email' => $admin->email, 'password' => 'password'])->assertRedirect(route('dashboard.admin.viewDash'));
    }

    public function test_un_organisateur_ne_peut_pas_changer_le_statut_de_l_evenement_d_un_autre(): void
    {
        $evenement = $this->evenementEnVente();
        $autre = $this->organisateur();

        $this->actingAs($autre)->patch(route('evenements.updateStatus', $evenement), ['statut' => 'suspendu'])->assertForbidden();
        $this->assertSame(EvenementStatut::OUVERT, $evenement->fresh()->statut);
    }

    public function test_un_organisateur_ne_peut_pas_regenerer_ou_telecharger_le_billet_d_un_autre(): void
    {
        $evenement = $this->evenementEnVente();
        $billet = \App\Models\Billet::factory()->create(['evenement_id' => $evenement->id, 'type_billet_id' => $evenement->tarifs->first()->type_billet_id]);

        $this->actingAs($this->organisateur())->post(route('billet.regenerer', $billet))->assertForbidden();
        $this->actingAs($this->organisateur())->get(route('billet.pdf', $billet))->assertForbidden();
    }

    public function test_seul_le_super_admin_cree_des_administrateurs(): void
    {
        $data = ['name' => 'Nouvel admin', 'email' => 'na@kimiaticket.test', 'password' => 'Secret123', 'role' => 'admin'];

        $this->actingAs($this->admin())->post(route('users.store'), $data)->assertForbidden();
        $this->actingAs($this->admin(super: true))->post(route('users.store'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'na@kimiaticket.test', 'role' => 'admin']);
        $this->assertDatabaseHas('admins', ['user_id' => User::where('email', 'na@kimiaticket.test')->value('id')]);
    }

    public function test_les_admins_gerent_organisateurs_et_controleurs_le_super_admin_non(): void
    {
        $orga = ['name' => 'Orga', 'email' => 'orga@kimiaticket.test', 'password' => 'Secret123', 'role' => 'organisateur'];

        $this->actingAs($this->admin(super: true))->post(route('users.store'), $orga)->assertForbidden();
        $this->actingAs($this->admin())->post(route('users.store'), $orga)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('organisateurs', ['user_id' => User::where('email', 'orga@kimiaticket.test')->value('id')]);

        // un admin ne peut ni modifier un autre admin ni promouvoir un compte administrateur
        $autreAdmin = $this->admin();
        $this->actingAs($this->admin())->put(route('users.update', $autreAdmin), ['name' => 'x', 'email' => $autreAdmin->email, 'role' => 'admin'])->assertForbidden();
        $orgaUser = User::where('email', 'orga@kimiaticket.test')->first();
        $this->actingAs($this->admin())->put(route('users.update', $orgaUser), ['name' => 'x', 'email' => $orgaUser->email, 'role' => 'admin'])->assertForbidden();
    }

    public function test_regle_de_creation_des_comptes(): void
    {
        $orga = ['name' => 'Orga Règle', 'email' => 'regle@kimiaticket.test', 'telephone' => '+243810000009', 'password' => 'Secret123'];

        // Le super admin ne crée pas d'organisateur, ni par Comptes ni par la page Organisateurs
        $this->actingAs($this->admin(super: true))->post(route('admin.organisateurs.store'), $orga)->assertForbidden();
        $this->actingAs($this->admin(super: true))->post(route('users.store'), $orga + ['role' => 'organisateur'])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'regle@kimiaticket.test']);

        // L'administrateur ne crée pas d'administrateur, mais crée des organisateurs
        $this->actingAs($this->admin())->post(route('users.store'), ['name' => 'A', 'email' => 'a2@kimiaticket.test', 'password' => 'Secret123', 'role' => 'admin'])->assertForbidden();
        $this->actingAs($this->admin())->post(route('admin.organisateurs.store'), $orga)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'regle@kimiaticket.test', 'role' => 'organisateur']);
    }

    public function test_le_journal_d_audit_est_reserve_au_super_admin(): void
    {
        $this->actingAs($this->admin())->get(route('admin.audit.index'))->assertForbidden();
        $this->actingAs($this->admin(super: true))->get(route('admin.audit.index'))->assertOk();
    }

    public function test_l_api_publique_masque_les_brouillons_et_les_donnees_personnelles(): void
    {
        $ouvert = $this->evenementEnVente();
        $brouillon = $this->evenementEnVente(statut: EvenementStatut::BROUILLON);

        $response = $this->getJson('/api/v1/evenements')->assertOk();
        $noms = collect($response->json('data'))->pluck('nom');

        $this->assertTrue($noms->contains($ouvert->nom));
        $this->assertFalse($noms->contains($brouillon->nom));
        $this->assertStringNotContainsString($ouvert->organisateur->user->email, $response->getContent());
        $this->assertStringNotContainsString($ouvert->organisateur->telephone, $response->getContent());

        $this->getJson('/api/v1/evenements/'.$brouillon->url_evenement)->assertNotFound();
    }

    public function test_la_reinitialisation_ne_revele_pas_si_un_compte_existe(): void
    {
        $existe = $this->post('/forgot-password', ['email' => User::factory()->create()->email]);
        $inconnu = $this->post('/forgot-password', ['email' => 'personne@nulle-part.cd']);

        $this->assertSame($existe->getSession()->get('status'), $inconnu->getSession()->get('status'));
        $inconnu->assertSessionHasNoErrors();
    }
}
