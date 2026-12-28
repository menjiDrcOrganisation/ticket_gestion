<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/** Données publiques d'un événement : aucune donnée personnelle d'organisateur ni de contrôleur. */
class EvenementPublicResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $ressource = $this->ressource->sortByDesc('id')->first();

        return [
            'id' => $this->id,
            'nom' => $this->nom,
            'url_evenement' => $this->url_evenement,
            'statut' => $this->statut->value,
            'statut_libelle' => $this->statut->label(),
            'vente_ouverte' => $this->canSell(),
            'date_debut' => $this->date_debut?->toIso8601String(),
            'date_fin' => $this->date_fin?->toIso8601String(),
            'heure_debut' => $this->heure_debut,
            'heure_fin' => $this->heure_fin,
            'adresse' => $this->adresse,
            'salle' => $this->salle,
            'type_evenement' => $this->typeEvenement?->nom_type,
            'organisateur' => $this->organisateur?->user?->name,
            'artiste' => $ressource ? [
                'nom' => $ressource->nom_artiste,
                'accroche' => $ressource->phrase_accroche,
                'a_propos' => $ressource->a_propos,
            ] : null,
            'affiche_url' => $ressource?->photo_affiche
                && Storage::disk('public')->exists($ressource->photo_affiche)
                    ? Storage::disk('public')->url($ressource->photo_affiche)
                    : asset('brand/kimia-symbole-rouge.png'),
            // compatibilité avec le front existant
            'ressource' => $this->ressource->map(fn ($r) => [
                'nom_artiste' => $r->nom_artiste,
                'phrase_accroche' => $r->phrase_accroche,
                'a_propos' => $r->a_propos,
                'photo_affiche' => $r->photo_affiche,
            ])->values(),
            'type_billets' => $this->tarifs->filter(fn ($t) => $t->typeBillet?->actif)->map(fn ($t) => [
                'id' => $t->type_billet_id,
                'nom_type' => $t->typeBillet?->nom_type,
                'prix_unitaire' => (float) $t->prix_unitaire,
                'devise' => $t->devise,
                'prix_formate' => $t->prixFormate(),
                'disponible' => $t->nombre_billet > 0,
                'places_restantes' => $t->nombre_billet <= 50 ? $t->nombre_billet : null,
                'pivot' => [
                    'nombre_billet' => $t->nombre_billet,
                    'prix_unitaire' => (float) $t->prix_unitaire,
                    'devise' => $t->devise,
                ],
            ])->values(),
        ];
    }
}
