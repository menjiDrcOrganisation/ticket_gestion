<?php

namespace Tests\Feature;

use App\Models\Billet;
use App\Models\Evenement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BilletModeleTest extends TestCase
{
    use RefreshDatabase;

    public static function variantes(): array
    {
        return [['standard'], ['vip'], ['invitation']];
    }

    #[DataProvider('variantes')]
    public function test_l_admin_previsualise_le_billet_modele_sans_rien_enregistrer(string $variante): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($admin)->get(route('type_billet.modele', $variante));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringStartsWith('inline;', $response->headers->get('Content-Disposition'));
        $this->assertSame(0, Billet::count());
        $this->assertSame(0, Evenement::count());
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public function test_le_super_admin_telecharge_le_billet_modele(): void
    {
        $super = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

        $response = $this->actingAs($super)->get(route('type_billet.modele', ['vip', 'telecharger' => 1]));

        $response->assertOk();
        $this->assertStringStartsWith('attachment;', $response->headers->get('Content-Disposition'));
    }

    public function test_le_bouton_est_affiche_sur_la_page_des_categories(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)->get(route('type_billet.index'))
            ->assertOk()
            ->assertSee('Billet modèle')
            ->assertSee(route('type_billet.modele', 'standard'), false);
    }

    public function test_organisateur_controleur_et_invite_n_y_ont_pas_acces(): void
    {
        $url = route('type_billet.modele', 'standard');

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ORGANISATEUR]))->get($url)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => User::ROLE_SCANNEUR]))->get($url)->assertForbidden();
    }

    public function test_une_variante_inconnue_renvoie_404(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)->get('/type_billet/modele/inconnu')->assertNotFound();
    }
}
