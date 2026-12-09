<?php

namespace Tests\Feature;

use App\Models\TypeBillet;
use App\Models\TypeEvenement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReferentielsTest extends TestCase
{
    use RefreshDatabase;

    public function test_referentiels_group_ticket_categories_and_event_types(): void
    {
        TypeBillet::factory()->create(['actif' => true]);
        TypeBillet::factory()->create(['actif' => false]);
        TypeEvenement::factory()->create(['nom_type' => 'Festival']);

        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('referentiels.index'))
            ->assertOk()
            ->assertSee('Gestion des référentiels')
            ->assertSee('Catégories de billets')
            ->assertSee("Types d'événement", false)
            ->assertSee('Gérer les catégories')
            ->assertSee('Gérer les types')
            ->assertSee(route('type_billet.index'), false)
            ->assertSee(route('typeEvenement.index'), false);

        $this->actingAs($admin)
            ->get(route('type_billet.index'))
            ->assertOk()
            ->assertSee('Référentiels')
            ->assertSee(route('referentiels.index'), false);

        $this->actingAs($admin)
            ->get(route('typeEvenement.index'))
            ->assertOk()
            ->assertSee('Référentiels')
            ->assertSee(route('referentiels.index'), false);
    }
}
