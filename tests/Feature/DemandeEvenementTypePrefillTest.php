<?php

namespace Tests\Feature;

use App\Models\DemandeEvenement;
use App\Models\TypeEvenement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemandeEvenementTypePrefillTest extends TestCase
{
    use RefreshDatabase;

    public function test_matching_request_type_is_selected_when_creating_an_event(): void
    {
        $type = TypeEvenement::factory()->create(['nom_type' => 'Concert']);

        $this->actingAs($this->admin())
            ->get(route('evenements.create', ['nom' => 'Concert du soir', 'type_evenement' => ' concert ']))
            ->assertOk()
            ->assertSee('<option value="'.$type->id.'" selected>Concert</option>', false)
            ->assertSee('value="Concert du soir"', false);
    }

    public function test_unknown_request_type_is_prefilled_as_a_new_type(): void
    {
        $this->actingAs($this->admin())
            ->get(route('evenements.create', ['type_evenement' => 'Afro Jazz']))
            ->assertOk()
            ->assertSee('name="type_evenement_nom"', false)
            ->assertSee('value="Afro Jazz"', false)
            ->assertSee('newType: true', false);
    }

    public function test_request_create_action_carries_the_event_type_to_the_form(): void
    {
        DemandeEvenement::factory()->create([
            'nom_evenement' => 'Soirée ciblée',
            'type_evenement' => 'Afro Jazz',
            'statut' => 'en_attente',
        ]);

        $this->actingAs($this->admin())
            ->get(route('demandeEvenement.index'))
            ->assertOk()
            ->assertSee('nom=Soir%C3%A9e%20cibl%C3%A9e&amp;type_evenement=Afro%20Jazz', false);
    }
}
