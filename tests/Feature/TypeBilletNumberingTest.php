<?php

namespace Tests\Feature;

use App\Models\TypeBillet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TypeBilletNumberingTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_number_is_its_permanent_identifier_not_its_list_position(): void
    {
        TypeBillet::factory()->create(['nom_type' => 'Z Catégorie créée en premier']);
        $secondCategory = TypeBillet::factory()->create(['nom_type' => 'A Catégorie créée ensuite']);

        $this->actingAs($this->admin())
            ->get(route('type_billet.index', ['per_page' => 1, 'page' => 2]))
            ->assertOk()
            ->assertSee('N° catégorie')
            ->assertSee('<td class="font-mono text-ink-muted">'.$secondCategory->id.'</td>', false)
            ->assertSee('A Catégorie créée ensuite')
            ->assertDontSee('Z Catégorie créée en premier');
    }

    public function test_event_ticket_categories_display_their_persistent_category_number(): void
    {
        TypeBillet::factory()->create(['nom_type' => 'Catégorie antérieure']);
        $event = $this->evenementEnVente();
        $categoryId = $event->tarifs->firstOrFail()->type_billet_id;

        $this->actingAs($this->admin())
            ->get(route('evenements.show', $event))
            ->assertOk()
            ->assertSee('N° catégorie')
            ->assertSee('<td class="font-mono text-ink-muted">'.$categoryId.'</td>', false);
    }
}
