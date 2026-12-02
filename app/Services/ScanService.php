<?php

namespace App\Services;

use App\Enums\BilletStatut;
use App\Models\Billet;
use App\Models\Evenement;
use App\Models\Scan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Contrôle d'accès : vérification puis consommation atomique des entrées d'un billet.
 *
 * - La consommation se fait dans une transaction SQL avec verrou (lockForUpdate) :
 *   deux contrôleurs qui scannent le même billet au même instant ne peuvent pas dépasser le quota.
 * - Chaque tentative (acceptée ou refusée) est enregistrée dans `scans` pour gérer les litiges.
 */
class ScanService
{
    /** @return array<int, int> */
    public function allowedEventIds(User $user): array
    {
        if ($user->isAdmin()) {
            return Evenement::pluck('id')->all();
        }

        return Evenement::query()->ownedBy($user)->pluck('id')->all();
    }

    /** Lecture seule : ce que le contrôleur voit avant de valider. */
    public function preview(User $user, string $code, ?int $eventId): array
    {
        [$billet, $error] = $this->locate($user, $code, $eventId);

        if ($error) {
            return $error;
        }

        $motif = $this->refusalReason($billet);

        return [
            'valid' => $motif === null,
            'status' => $motif === null ? 'ok' : $motif,
            'message' => $motif === null
                ? ($billet->quantite_fictif > 1 ? "{$billet->quantite_fictif} entrées disponibles" : '1 entrée disponible')
                : $this->message($motif, $billet),
            'billet' => $this->present($billet),
        ];
    }

    public function consume(User $user, string $code, int $quantite, ?int $eventId, ?string $ip = null, ?string $agent = null): array
    {
        [$found, $error] = $this->locate($user, $code, $eventId);

        if ($error) {
            $this->record($user, null, $eventId, $code, 0, Scan::REFUSE, $error['status'], null, $ip, $agent);

            return $error;
        }

        return DB::transaction(function () use ($user, $found, $code, $quantite, $ip, $agent) {
            /** @var Billet $billet */
            $billet = Billet::with(['evenement', 'type_billet'])->lockForUpdate()->find($found->id);

            $motif = $this->refusalReason($billet);

            if ($motif === null && $quantite > $billet->quantite_fictif) {
                $motif = 'quantite_insuffisante';
            }

            if ($motif !== null) {
                $this->record($user, $billet, $billet->evenement_id, $code, $quantite, Scan::REFUSE, $motif, $billet->quantite_fictif, $ip, $agent);

                return [
                    'valid' => false,
                    'status' => $motif,
                    'message' => $this->message($motif, $billet, $quantite),
                    'billet' => $this->present($billet),
                ];
            }

            $restant = $billet->quantite_fictif - $quantite;
            $billet->quantite_fictif = $restant;
            if ($restant === 0) {
                $billet->statut = BilletStatut::UTILISE;
            }
            $billet->save();

            $this->record($user, $billet, $billet->evenement_id, $code, $quantite, Scan::ACCEPTE, null, $restant, $ip, $agent);

            return [
                'valid' => true,
                'status' => 'accepte',
                'message' => $quantite > 1 ? "{$quantite} entrées validées" : 'Entrée validée',
                'billet' => $this->present($billet),
            ];
        });
    }

    /** @return array{0: ?Billet, 1: ?array} */
    private function locate(User $user, string $code, ?int $eventId): array
    {
        $code = strtoupper(trim($code));
        $allowed = $this->allowedEventIds($user);

        if ($allowed === []) {
            return [null, ['valid' => false, 'status' => 'non_autorise', 'message' => 'Aucun événement ne vous est attribué.']];
        }
        if ($eventId && ! in_array($eventId, $allowed, true)) {
            return [null, ['valid' => false, 'status' => 'non_autorise', 'message' => 'Événement non autorisé.']];
        }

        $billet = Billet::with(['evenement', 'type_billet'])->where('code_billet', $code)->first();

        if (! $billet) {
            return [null, ['valid' => false, 'status' => 'inconnu', 'message' => 'Billet inconnu. Ce QR code n\'est pas un billet Kimia.']];
        }

        $scope = $eventId ? [$eventId] : $allowed;
        if (! in_array($billet->evenement_id, $scope, true)) {
            return [null, ['valid' => false, 'status' => 'autre_evenement', 'message' => 'Ce billet est valable pour un autre événement : '.($billet->evenement?->nom ?? '—')]];
        }

        return [$billet, null];
    }

    private function refusalReason(Billet $billet): ?string
    {
        return match (true) {
            $billet->statut === BilletStatut::ANNULE => 'annule',
            ! $billet->evenement?->statut?->canScan() => 'evenement_ferme',
            $billet->quantite_fictif <= 0 || $billet->statut === BilletStatut::UTILISE => 'deja_utilise',
            default => null,
        };
    }

    private function message(string $motif, Billet $billet, int $quantite = 1): string
    {
        $dernier = $billet->scans()->where('resultat', Scan::ACCEPTE)->latest('id')->first();

        return match ($motif) {
            'annule' => 'Billet annulé (remboursé). Entrée refusée.',
            'evenement_ferme' => 'Contrôle impossible : événement '.mb_strtolower($billet->evenement?->statut?->label() ?? 'indisponible').'.',
            'deja_utilise' => 'Billet déjà utilisé'.($dernier ? ' le '.$dernier->created_at->format('d/m à H:i') : '').'.',
            'quantite_insuffisante' => "Seulement {$billet->quantite_fictif} entrée(s) restante(s), {$quantite} demandée(s).",
            default => 'Entrée refusée.',
        };
    }

    private function present(Billet $billet): array
    {
        return [
            'code' => $billet->code_billet,
            'nom' => $billet->nom_auteur,
            'categorie' => $billet->type_billet?->nom_type,
            'evenement' => $billet->evenement?->nom,
            'quantite' => (int) $billet->quantite,
            'restant' => (int) $billet->quantite_fictif,
            'statut' => $billet->statut?->label(),
        ];
    }

    private function record(User $user, ?Billet $billet, ?int $eventId, string $code, int $qty, string $resultat, ?string $motif, ?int $restant, ?string $ip, ?string $agent): void
    {
        Scan::create([
            'billet_id' => $billet?->id,
            'evenement_id' => $billet?->evenement_id ?? $eventId,
            'user_id' => $user->id,
            'code_scanne' => mb_substr($code, 0, 100),
            'quantite' => max(0, $qty),
            'resultat' => $resultat,
            'motif' => $motif,
            'restant_apres' => $restant,
            'ip_address' => $ip,
            'user_agent' => $agent ? mb_substr($agent, 0, 255) : null,
            'created_at' => now(),
        ]);
    }
}
