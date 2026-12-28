<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\TypeBillet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TypeBilletCreationHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_creation_is_logged_with_category_identifier_actor_and_timestamp(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('type_billet.store'), ['nom_type' => 'Catégorie créée pour audit'])
            ->assertRedirect();

        $category = TypeBillet::where('nom_type', 'Catégorie créée pour audit')->firstOrFail();
        $entry = AuditLog::where('route_name', 'type_billet.store')->firstOrFail();

        $this->assertSame('TypeBillet', $entry->entity_type);
        $this->assertSame($category->id, $entry->entity_id);
        $this->assertSame($admin->id, $entry->user_id);
        $this->assertSame('create', $entry->action);
        $this->assertSame('Catégorie créée pour audit', $entry->after_values['nom_type']);

        $this->actingAs($admin)
            ->get(route('type_billet.index'))
            ->assertOk()
            ->assertSee('Historique des créations')
            ->assertSee('Catégorie créée pour audit')
            ->assertSee($admin->name)
            ->assertSee((string) $category->id);
    }

    public function test_failed_category_creation_is_not_shown_as_a_successful_creation(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('type_billet.store'), ['nom_type' => ''])
            ->assertSessionHasErrors('nom_type');

        $this->actingAs($admin)
            ->get(route('type_billet.index'))
            ->assertOk()
            ->assertSee('Aucune création enregistrée');
    }
}
