<?php

namespace Tests\Feature;

use App\Models\EvenementTypeBillet;
use App\Models\TypeBillet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TypeBilletRevocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_revoke_and_reactivate_a_category_without_deleting_it(): void
    {
        $category = TypeBillet::factory()->create(['nom_type' => 'Catégorie historique']);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->patch(route('type_billet.updateStatus', $category), ['actif' => 0])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('type_billets', ['id' => $category->id, 'actif' => false]);
        $this->actingAs($admin)
            ->get(route('type_billet.index', ['statut' => 'revoque']))
            ->assertOk()
            ->assertSee('Catégorie historique')
            ->assertSee('Révoquée');

        $this->actingAs($admin)
            ->patch(route('type_billet.updateStatus', $category), ['actif' => 1])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('type_billets', ['id' => $category->id, 'actif' => true]);
    }

    public function test_rejected_category_cannot_be_purchased_but_previous_transaction_remains_consultable(): void
    {
        $event = $this->evenementEnVente(stock: 5);
        $category = $event->tarifs()->firstOrFail()->typeBillet;
        $requestData = $this->achat($event);
        $created = $this->postJson('/api/v1/transactions/initier', $requestData)->assertCreated();
        $reference = $created->json('transaction.reference');

        $this->actingAs($this->admin())
            ->patch(route('type_billet.updateStatus', $category), ['actif' => 0])
            ->assertSessionHasNoErrors();

        $this->postJson('/api/v1/transactions/initier', $requestData)
            ->assertStatus(422)
            ->assertJson(['code' => 'ticket_type_revoked']);

        $this->assertSame(3, $event->tarifs()->firstOrFail()->fresh()->nombre_billet);
        $this->assertDatabaseHas('transactions', ['reference' => $reference]);
        $this->getJson('/api/v1/transactions/'.$reference.'/recapitulatif')
            ->assertOk()
            ->assertJsonPath('transaction.billet.type', $category->nom_type);
    }

    public function test_revoked_categories_are_hidden_from_public_offers_and_new_event_configuration(): void
    {
        $event = $this->evenementEnVente();
        $revoked = TypeBillet::factory()->create(['nom_type' => 'Catégorie révoquée', 'actif' => false]);
        EvenementTypeBillet::create([
            'evenement_id' => $event->id,
            'type_billet_id' => $revoked->id,
            'nombre_billet' => 4,
            'quantite_initiale' => 4,
            'prix_unitaire' => 100,
            'devise' => 'CDF',
        ]);

        $this->getJson('/api/v1/evenements/'.$event->url_evenement)
            ->assertOk()
            ->assertJsonMissing(['nom_type' => 'Catégorie révoquée']);

        $this->actingAs($this->admin())
            ->get(route('evenements.create'))
            ->assertOk()
            ->assertDontSee('<option value="'.$revoked->id.'"', false);
    }

    public function test_revoked_category_cannot_be_added_to_an_existing_event(): void
    {
        $event = $this->evenementEnVente();
        $revoked = TypeBillet::factory()->create(['actif' => false]);

        $this->actingAs($this->admin())
            ->put(route('evenements.tarifs', $event), [
                'nouveau' => [
                    'type_billet_id' => $revoked->id,
                    'quantite' => 10,
                    'prix_unitaire' => 100,
                    'devise' => 'CDF',
                ],
            ])
            ->assertSessionHasErrors('nouveau.type_billet_id');

        $this->assertDatabaseMissing('evenement_type_billets', [
            'evenement_id' => $event->id,
            'type_billet_id' => $revoked->id,
        ]);
    }
}
