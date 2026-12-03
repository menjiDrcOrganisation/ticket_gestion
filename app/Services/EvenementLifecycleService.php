<?php

namespace App\Services;

use App\Enums\EvenementStatut;
use App\Models\AuditLog;
use App\Models\Evenement;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Transitions de statut d'un événement (issue #40 : suspendre / rouvrir sans perte de données).
 * Une suspension n'efface rien : billets vendus, statistiques et scans sont conservés,
 * seule la vente est interrompue. La réouverture remet l'événement en vente tel quel.
 */
class EvenementLifecycleService
{
    public function transition(Evenement $evenement, EvenementStatut $cible, User $user, ?string $motif = null): Evenement
    {
        $actuel = $evenement->statut;

        $autorisees = $user->isAdmin() ? $actuel->allowedTransitions() : $actuel->organiserTransitions();

        if (! in_array($cible, $autorisees, true)) {
            throw ValidationException::withMessages([
                'statut' => "Passage de « {$actuel->label()} » à « {$cible->label()} » non autorisé.",
            ]);
        }

        if ($cible === EvenementStatut::OUVERT && ! $evenement->estAttribue()) {
            throw ValidationException::withMessages([
                'statut' => 'Impossible d\'ouvrir la vente : attribuez d\'abord l\'événement à un organisateur.',
            ]);
        }

        if ($cible === EvenementStatut::OUVERT && $evenement->date_fin?->isPast()) {
            throw ValidationException::withMessages([
                'statut' => 'Impossible d\'ouvrir la vente : la date de fin de l\'événement est dépassée.',
            ]);
        }

        if ($cible === EvenementStatut::OUVERT && ! $evenement->tarifs()->where('nombre_billet', '>', 0)->exists()) {
            throw ValidationException::withMessages([
                'statut' => 'Impossible d\'ouvrir la vente : aucune catégorie de billet n\'a de places disponibles.',
            ]);
        }

        $evenement->update([
            'statut' => $cible,
            'statut_motif' => $motif,
            'statut_change_at' => now(),
        ]);

        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'status_change',
            'entity_type' => 'Evenement',
            'entity_id' => $evenement->id,
            'route_name' => request()?->route()?->getName(),
            'method' => request()?->method() ?? 'CLI',
            'url' => (string) (request()?->fullUrl() ?? 'cli'),
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
            'status_code' => 200,
            'before_values' => ['statut' => $actuel->value],
            'after_values' => ['statut' => $cible->value, 'motif' => $motif],
        ]);

        return $evenement;
    }
}
