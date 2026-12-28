<?php

namespace Tests\Feature;

use App\Models\DemandeEvenement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemandeEvenementListTest extends TestCase
{
    use RefreshDatabase;

    public function test_request_list_shows_structured_columns_details_and_actions(): void
    {
        DemandeEvenement::factory()->create([
            'nom_evenement' => 'Festival du quartier',
            'type_evenement' => 'Festival',
            'contact_organisateur' => 'organisateur@example.test',
            'description' => 'Une description complète pour le détail de la demande.',
            'statut' => 'en_attente',
        ]);

        $this->actingAs($this->admin())
            ->get(route('demandeEvenement.index'))
            ->assertOk()
            ->assertSee('Demande')
            ->assertSee('Type')
            ->assertSee('Contact')
            ->assertSee('Aperçu')
            ->assertSee('Statut')
            ->assertSee('Actions')
            ->assertSee('Festival du quartier')
            ->assertSee('Une description complète pour le détail de la demande.')
            ->assertSee('Voir la demande')
            ->assertSee("Créer l'événement", false)
            ->assertSee('Valider')
            ->assertSee('Clôturer')
            ->assertSee('Modifier')
            ->assertSee('Supprimer');
    }
}
