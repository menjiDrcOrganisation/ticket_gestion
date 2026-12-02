<?php

namespace Tests;

use App\Enums\EvenementStatut;
use App\Models\Evenement;
use App\Models\EvenementTypeBillet;
use App\Models\Organisateur;
use App\Models\Scanneur;
use App\Models\TypeBillet;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('public');
    }

    protected function admin(bool $super = false): User
    {
        $user = User::factory()->create(['role' => $super ? 'super_admin' : 'admin']);
        $user->admin()->create(['telephone' => '+243800000000']);

        return $user;
    }

    protected function organisateur(): User
    {
        return Organisateur::factory()->create()->user;
    }

    /** Événement ouvert avec une catégorie de billets en stock. */
    protected function evenementEnVente(?User $organisateur = null, int $stock = 100, float $prix = 10000, string $devise = 'CDF', EvenementStatut $statut = EvenementStatut::OUVERT): Evenement
    {
        $organisateur ??= $this->organisateur();
        $scanneur = Scanneur::factory()->create();

        $evenement = Evenement::factory()->create([
            'organisateur_id' => $organisateur->organisateur->id,
            'scanneur_id' => $scanneur->id,
            'statut' => $statut,
        ]);

        EvenementTypeBillet::create([
            'evenement_id' => $evenement->id,
            'type_billet_id' => TypeBillet::factory()->create()->id,
            'nombre_billet' => $stock,
            'quantite_initiale' => $stock,
            'prix_unitaire' => $prix,
            'devise' => $devise,
        ]);

        return $evenement->load('tarifs');
    }

    protected function achat(Evenement $evenement, array $overrides = []): array
    {
        $tarif = $evenement->tarifs->first();

        return array_merge([
            'id_evenement' => $evenement->id,
            'type_billet' => $tarif->type_billet_id,
            'nombre_reel' => 2,
            'nom_complet_client' => 'Grace Kabongo',
            'numero_client' => '+243810000001',
            'email_client' => 'grace@example.com',
            'service' => 'MPESA',
            'devise' => $tarif->devise,
            'passerelle' => 'fake',
        ], $overrides);
    }
}
