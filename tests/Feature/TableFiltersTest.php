<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\NotificationCampaign;
use App\Models\Organisateur;
use App\Models\Scanneur;
use App\Models\TypeEvenement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TableFiltersTest extends TestCase
{
    use RefreshDatabase;

    public function test_type_evenement_search_returns_only_matching_results(): void
    {
        TypeEvenement::factory()->create(['nom_type' => 'Concert ciblé']);
        TypeEvenement::factory()->create(['nom_type' => 'Conférence exclue']);

        $this->actingAs($this->admin())
            ->get(route('typeEvenement.index', ['q' => 'ciblé']))
            ->assertOk()
            ->assertSee('Concert ciblé')
            ->assertDontSee('Conférence exclue');
    }

    public function test_account_status_filter_limits_the_table_results(): void
    {
        User::factory()->create(['name' => 'Compte actif visible', 'role' => 'organisateur', 'actif' => true]);
        User::factory()->create(['name' => 'Compte désactivé visible', 'role' => 'organisateur', 'actif' => false]);

        $this->actingAs($this->admin())
            ->get(route('user.index', ['actif' => 'desactive']))
            ->assertOk()
            ->assertSee('Compte désactivé visible')
            ->assertDontSee('Compte actif visible');
    }

    public function test_organisateur_status_filter_is_applied_to_the_whole_search(): void
    {
        $inactive = Organisateur::factory()->create(['telephone' => '+243800000111']);
        $inactive->user->update(['name' => 'Organisateur désactivé', 'actif' => false]);
        $active = Organisateur::factory()->create(['telephone' => '+243800000111']);
        $active->user->update(['name' => 'Organisateur actif', 'actif' => true]);

        $this->actingAs($this->admin())
            ->get(route('admin.organisateurs.index', ['q' => '+243800000111', 'statut' => 'actif']))
            ->assertOk()
            ->assertSee('Organisateur actif')
            ->assertDontSee('Organisateur désactivé');
    }

    public function test_audit_search_matches_routes_and_excludes_other_entries(): void
    {
        $superAdmin = $this->admin(super: true);
        AuditLog::create([
            'user_id' => $superAdmin->id,
            'action' => 'update',
            'entity_type' => 'Evenement',
            'route_name' => 'evenements.rapport.cible',
            'method' => 'GET',
            'url' => '/evenements/rapport',
            'status_code' => 200,
        ]);
        AuditLog::create([
            'user_id' => $superAdmin->id,
            'action' => 'update',
            'entity_type' => 'Evenement',
            'route_name' => 'evenements.autre',
            'method' => 'GET',
            'url' => '/evenements',
            'status_code' => 200,
        ]);

        $this->actingAs($superAdmin)
            ->get(route('admin.audit.index', ['q' => 'rapport.cible']))
            ->assertOk()
            ->assertSee('evenements.rapport.cible')
            ->assertDontSee('evenements.autre');
    }

    public function test_notification_search_and_status_filters_are_combined(): void
    {
        NotificationCampaign::create([
            'name' => 'Rappel équipe cible',
            'message' => 'Message à envoyer.',
            'channels' => ['email'],
            'trigger' => 'manual',
            'scheduled_at' => now()->addDay(),
        ]);
        NotificationCampaign::create([
            'name' => 'Autre campagne exclue',
            'message' => 'Déjà traitée.',
            'channels' => ['email'],
            'trigger' => 'manual',
            'sent_at' => now(),
        ]);

        $this->actingAs($this->admin())
            ->get(route('admin.notifications.index', ['q' => 'équipe cible', 'statut' => 'planifiee']))
            ->assertOk()
            ->assertSee('Rappel équipe cible')
            ->assertDontSee('Autre campagne exclue');
    }

    public function test_notification_failure_filter_only_returns_campaigns_with_failed_recipients(): void
    {
        $failed = NotificationCampaign::create([
            'name' => 'Échec SMS ciblé',
            'message' => 'Un SMS a échoué.',
            'channels' => ['sms'],
            'trigger' => 'manual',
        ]);
        $failed->recipients()->create(['phone' => '+243800000001', 'sms_status' => 'failed']);

        $successful = NotificationCampaign::create([
            'name' => 'Campagne réussie exclue',
            'message' => 'Un SMS envoyé.',
            'channels' => ['sms'],
            'trigger' => 'manual',
        ]);
        $successful->recipients()->create(['phone' => '+243800000002', 'sms_status' => 'sent']);

        $this->actingAs($this->admin())
            ->get(route('admin.notifications.index', ['statut' => 'echec']))
            ->assertOk()
            ->assertSee('Échec SMS ciblé')
            ->assertDontSee('Campagne réussie exclue');
    }

    public function test_organisateur_can_search_and_filter_own_withdrawals(): void
    {
        $organisateur = $this->organisateur();
        $organisateur->organisateur->retraits()->create([
            'nom_detenteur' => 'Compte mobile cible',
            'montant' => 100,
            'devise' => 'CDF',
            'date' => now(),
            'statut' => 'refuse',
        ]);
        $organisateur->organisateur->retraits()->create([
            'nom_detenteur' => 'Autre bénéficiaire',
            'montant' => 200,
            'devise' => 'USD',
            'date' => now(),
            'statut' => 'en_attente',
        ]);

        $this->actingAs($organisateur)
            ->get(route('retrait.index', ['q' => 'Compte mobile', 'statut' => 'refuse', 'devise' => 'CDF']))
            ->assertOk()
            ->assertSee('Compte mobile cible')
            ->assertDontSee('Autre bénéficiaire');
    }

    public function test_organisateur_can_filter_controllers_by_name(): void
    {
        $organisateur = $this->organisateur();
        $scannerCible = Scanneur::factory()->create(['organisateur_id' => $organisateur->organisateur->id]);
        $scannerCible->user->update(['name' => 'Contrôleur ciblé']);
        $scannerAutre = Scanneur::factory()->create(['organisateur_id' => $organisateur->organisateur->id]);
        $scannerAutre->user->update(['name' => 'Contrôleur exclu']);

        $this->actingAs($organisateur)
            ->get(route('controleurs.index', ['q' => 'ciblé']))
            ->assertOk()
            ->assertSee('Contrôleur ciblé')
            ->assertDontSee('Contrôleur exclu');
    }
}
