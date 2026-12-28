<?php

namespace App\Services;

use App\Enums\BilletStatut;
use App\Enums\RetraitStatut;
use App\Enums\TransactionStatut;
use App\Models\Organisateur;
use App\Models\Retrait;
use App\Models\Transaction;

/**
 * Solde d'un organisateur, par devise (jamais de total CDF + USD mélangé) :
 * encaissé (paiements confirmés) − billets annulés à rembourser − commission − retraits approuvés ou en attente.
 * « solde » peut être négatif (remboursement postérieur à un retrait) ; « disponible » est plafonné à 0.
 */
class OrganisateurBalanceService
{
    /** @return array<string, array{encaisse: float, a_rembourser: float, commission: float, retraits_approuves: float, retraits_en_attente: float, solde: float, disponible: float}> */
    public function forOrganisateur(Organisateur $organisateur): array
    {
        $rate = (float) config('kimia.commission_rate', 0);

        $encaisse = Transaction::query()
            ->join('evenements', 'evenements.id', '=', 'transactions.evenement_id')
            ->where('evenements.organisateur_id', $organisateur->id)
            ->whereIn('transactions.statut', TransactionStatut::paidValues())
            ->groupBy('transactions.devise')
            ->selectRaw('transactions.devise as devise, SUM(transactions.montant) as total')
            ->pluck('total', 'devise');

        // Billet annulé mais commande pas encore remboursée : cet argent revient au client, pas à l'organisateur.
        $annules = Transaction::query()
            ->join('evenements', 'evenements.id', '=', 'transactions.evenement_id')
            ->join('billets', 'billets.id', '=', 'transactions.billet_id')
            ->where('evenements.organisateur_id', $organisateur->id)
            ->where('billets.statut', BilletStatut::ANNULE->value)
            ->whereIn('transactions.statut', TransactionStatut::paidValues())
            ->groupBy('transactions.devise')
            ->selectRaw('transactions.devise as devise, SUM(transactions.montant) as total')
            ->pluck('total', 'devise');

        $retraits = Retrait::query()
            ->where('organisateur_id', $organisateur->id)
            ->whereIn('statut', [RetraitStatut::APPROUVE->value, RetraitStatut::EN_ATTENTE->value])
            ->groupBy('devise', 'statut')
            ->selectRaw('devise, statut, SUM(montant) as total')
            ->get();

        $result = [];
        foreach (['CDF', 'USD'] as $devise) {
            $brut = (float) ($encaisse[$devise] ?? 0);
            $aRembourser = (float) ($annules[$devise] ?? 0);
            $commission = round(($brut - $aRembourser) * $rate, 2);
            $approuves = (float) $retraits->where('devise', $devise)->where('statut', RetraitStatut::APPROUVE)->sum('total');
            $attente = (float) $retraits->where('devise', $devise)->where('statut', RetraitStatut::EN_ATTENTE)->sum('total');

            $solde = round($brut - $aRembourser - $commission - $approuves - $attente, 2);

            $result[$devise] = [
                'encaisse' => $brut,
                'a_rembourser' => $aRembourser,
                'commission' => $commission,
                'retraits_approuves' => $approuves,
                'retraits_en_attente' => $attente,
                'solde' => $solde,
                'disponible' => max(0.0, $solde),
            ];
        }

        return $result;
    }
}
