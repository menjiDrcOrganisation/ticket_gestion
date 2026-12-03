<?php

namespace Tests\Feature;

use App\Models\Billet;
use App\Models\Evenement;
use App\Models\Transaction;
use App\Models\TypeBillet;
use App\Models\TypeEvenement;
use App\Models\User;
use App\Services\TicketPdfService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** Rendu de toutes les pages du back-office avec un jeu de données réaliste. */
class PagesRenderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Le jeu de démo produit 21 ventes : générer 21 vrais PDF (dompdf) à chaque test coûtait plusieurs minutes de CPU.
        // Ici seul le rendu des pages est vérifié : un PDF minimal suffit. Le vrai rendu est couvert par
        // BilletModeleTest et PurchaseFlowTest.
        $this->instance(TicketPdfService::class, new class extends TicketPdfService
        {
            public function generate(Billet $billet, float $prixUnitaire, string $devise, float $total, string $transactionReference, ?Transaction $transaction = null): string
            {
                $fichier = 'billets/'.$billet->code_billet.'.pdf';
                Storage::disk('public')->put($fichier, "%PDF-1.4\n%%EOF\n");
                $billet->forceFill(['billetImage' => $fichier])->save();

                return $fichier;
            }
        });

        $this->seed(DatabaseSeeder::class);
        $this->seed(DemoSeeder::class);

        $this->app->forgetInstance(TicketPdfService::class);
    }

    public function test_pages_administrateur(): void
    {
        $admin = User::where('email', 'admin@kimiaticket.test')->first();
        $evenement = Evenement::first();
        $tx = Transaction::whereNotNull('billet_id')->first();

        foreach ([
            route('dashboard.admin.viewDash'), route('dashboard.admin.viewDash', ['days' => 7]),
            route('evenements.index'), route('evenements.index', ['statut' => 'suspendu']), route('evenements.index', ['archives' => 1]),
            route('evenements.create'), route('evenements.show', $evenement),
            route('transactions.index'), route('transactions.index', ['statut' => 'paye', 'q' => 'a']), route('transactions.show', $tx),
            route('transactions.show', Transaction::whereNull('billet_id')->first()),
            route('type_billet.index'), route('typeEvenement.index'), route('demandeEvenement.index'),
            route('dmd_retrait.index'), route('portefeulle.showMontantEvent'), route('user.index'),
            route('admin.organisateurs.index'), route('profile.edit'),
            route('scanneur.showScanner'), route('scanneur.historique'),
            route('evenements.show', Evenement::whereNull('organisateur_id')->first()),
        ] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }

        $this->actingAs($admin)
            ->get(route('admin.organisateurs.index'))
            ->assertOk()
            ->assertSee('aria-label="Pagination"', false)
            ->assertSee('aria-current="page"', false);
    }

    public function test_types_evenement_sont_paginees(): void
    {
        TypeEvenement::factory()->count(13)->sequence(
            ...array_map(fn ($index) => ['nom_type' => sprintf('ZZ Pagination Type %02d', $index)], range(1, 13))
        )->create();

        $admin = User::where('email', 'admin@kimiaticket.test')->first();

        $this->actingAs($admin)
            ->get(route('typeEvenement.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('ZZ Pagination Type 01');
    }

    public function test_categories_billet_acceptent_une_limite_de_page_bornee(): void
    {
        TypeBillet::factory()->count(10)->sequence(
            ...array_map(fn ($index) => ['nom_type' => sprintf('AAA Pagination Billet %02d', $index)], range(1, 10))
        )->create();

        $admin = User::where('email', 'admin@kimiaticket.test')->first();

        $this->actingAs($admin)
            ->get(route('type_billet.index', ['per_page' => 3, 'page' => 2]))
            ->assertOk()
            ->assertSee('AAA Pagination Billet 04')
            ->assertDontSee('AAA Pagination Billet 07')
            ->assertSee('per_page=3');

        $this->actingAs($admin)
            ->get(route('type_billet.index', ['per_page' => 99]))
            ->assertOk()
            ->assertSee('AAA Pagination Billet 06')
            ->assertDontSee('AAA Pagination Billet 07');
    }

    public function test_pages_super_administrateur_en_lecture(): void
    {
        $super = User::where('role', 'super_admin')->first();
        $evenement = Evenement::first();

        foreach ([
            route('dashboard.admin.viewDash'), route('evenements.index'), route('evenements.show', $evenement),
            route('transactions.index'), route('transactions.show', Transaction::first()), route('dmd_retrait.index'),
            route('portefeulle.showMontantEvent'), route('admin.organisateurs.index'), route('user.index'),
            route('admin.audit.index'), route('type_billet.index'), route('demandeEvenement.index'),
        ] as $url) {
            $this->actingAs($super)->get($url)->assertOk()->assertDontSee('Créer un événement');
        }

        $this->actingAs($super)->get(route('evenements.create'))->assertForbidden();
        $this->actingAs($super)->get(route('scanneur.showScanner'))->assertForbidden();
    }

    public function test_pages_organisateur(): void
    {
        $orga = User::where('email', 'organisateur@kimiaticket.test')->first();
        $evenement = $orga->organisateur->evenements()->first();

        foreach ([
            route('dashboard_orginasateur.show'), route('dashboard_orginasateur.show', ['event_id' => $evenement->id]),
            route('event_scanner.index'), route('billet.all'), route('billet.all', ['q' => 'a', 'statut' => 'valide']),
            route('retrait.index'), route('scanneur.showScanner'), route('scanneur.historique'), route('profile.edit'),
        ] as $url) {
            $this->actingAs($orga)->get($url)->assertOk();
        }

        $billet = Billet::whereIn('evenement_id', $orga->organisateur->evenements()->pluck('id'))->first();
        $this->actingAs($orga)->get(route('billet.pdf', $billet))->assertOk();
    }

    public function test_pages_controleur_et_publiques(): void
    {
        $scanneur = Evenement::first()->scanneur->user;
        $this->actingAs($scanneur)->get(route('scanneur.showScanner'))->assertOk()->assertSee('Scanner');
        $this->actingAs($scanneur)->get('/')->assertRedirect(route('scanneur.showScanner'));

        auth()->logout();
        $this->get(route('login'))->assertOk()->assertSee('Connexion');
        $this->get(route('password.request'))->assertOk();

        $billet = Billet::first();
        $this->get(route('billets.public', ['code' => $billet->code_billet]))->assertForbidden();
        $this->get(URL::signedRoute('billets.public', ['code' => $billet->code_billet]))->assertOk()->assertSee($billet->code_billet);
        $this->get(URL::signedRoute('billets.public.pdf', ['code' => $billet->code_billet]))->assertOk();
    }

    public function test_email_billet_et_pdf_se_rendent(): void
    {
        $tx = Transaction::whereNotNull('billet_id')->first();
        $html = (new \App\Mail\BilletAcheteMail($tx))->render();

        $this->assertStringContainsString($tx->billet->code_billet, $html);
        $this->assertStringContainsString('Ton billet est prêt', $html);
    }
}
