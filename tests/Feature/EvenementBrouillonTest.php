<?php

namespace Tests\Feature;

use App\Enums\EvenementStatut;
use App\Models\Evenement;
use App\Models\TypeBillet;
use App\Models\TypeEvenement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EvenementBrouillonTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_peut_enregistrer_un_evenement_en_brouillon_puis_le_modifier(): void
    {
        Mail::fake();
        $admin = $this->admin();
        $organisateur = $this->organisateur();
        $typeEvenement = TypeEvenement::factory()->create(['nom_type' => 'Concert']);
        $typeBillet = TypeBillet::factory()->create(['actif' => true]);
        $date = now()->addDays(3)->toDateString();

        $formulaire = [
            'nom_evenement' => 'Concert à vérifier',
            'type_evenement_id' => $typeEvenement->id,
            'date_debut' => $date,
            'date_fin' => $date,
            'heure_debut' => '18:00',
            'heure_fin' => '22:00',
            'salle' => 'Grande salle',
            'adresse' => 'Gombe',
            'ticket_type_id' => [$typeBillet->id],
            'quantite' => [$typeBillet->id => 25],
            'prix' => [$typeBillet->id => 10000],
            'devise' => [$typeBillet->id => 'CDF'],
            'nom_artiste' => 'Artiste test',
            'acroche' => 'Une soirée à ne pas manquer',
            'a_propos' => 'Informations à vérifier avant publication.',
            'photo_affiche' => UploadedFile::fake()->image('affiche.jpg'),
            'organisateur_mode' => 'existant',
            'organisateur_id' => $organisateur->organisateur->id,
            'publier' => '1',
            'enregistrer_comme' => 'brouillon',
        ];

        $this->actingAs($admin)
            ->get(route('evenements.create'))
            ->assertOk()
            ->assertSee('Enregistrer comme brouillon');

        $response = $this->actingAs($admin)->post(route('evenements.web.store'), $formulaire);
        $evenement = Evenement::where('nom', 'Concert à vérifier')->firstOrFail();

        $response->assertRedirect(route('evenements.show', $evenement));
        $this->assertSame(EvenementStatut::BROUILLON, $evenement->statut);
        $this->assertSame($typeEvenement->id, $evenement->type_evenement_id);
        $this->assertSame($organisateur->organisateur->id, $evenement->organisateur_id);
        $this->assertSame('Artiste test', $evenement->ressource()->firstOrFail()->nom_artiste);
        $this->assertSame(25, $evenement->tarifs()->firstOrFail()->quantite_initiale);

        $this->actingAs($admin)
            ->get(route('evenements.index', ['statut' => 'brouillon']))
            ->assertOk()
            ->assertSee('Concert à vérifier')
            ->assertSee('Brouillon');

        $publicEvents = $this->getJson('/api/v1/evenements')->assertOk()->json('data');
        $this->assertFalse(collect($publicEvents)->pluck('nom')->contains('Concert à vérifier'));

        $this->actingAs($admin)
            ->get(route('evenements.edit', $evenement))
            ->assertRedirect(route('evenements.show', [$evenement, 'edit' => 1]));

        $this->actingAs($admin)
            ->put(route('evenements.update', $evenement), [
                'nom' => 'Concert à compléter',
                'type_evenement_id' => $typeEvenement->id,
                'date_debut' => $date,
                'date_fin' => $date,
                'heure_debut' => '18:00',
                'heure_fin' => '22:00',
                'salle' => 'Grande salle',
                'adresse' => 'Gombe',
                'nom_artiste' => 'Artiste test',
                'acroche' => 'Une soirée à ne pas manquer',
                'a_propos' => 'Informations complétées.',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Concert à compléter', $evenement->fresh()->nom);
        $this->assertSame(EvenementStatut::BROUILLON, $evenement->fresh()->statut);
    }
}
