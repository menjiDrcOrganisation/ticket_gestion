<?php

namespace App\Services;

use App\Enums\RetraitStatut;
use App\Enums\TransactionStatut;
use App\Models\Organisateur;
use App\Models\Retrait;
use App\Models\Transaction;

/**
 * Solde d'un organisateur, par devise (jamais de total CDF + USD mélangé) :
 * encaissé (paiements confirmés) − commission − retraits approuvés ou en attente.
 */
class OrganisateurBalanceService
{
    /** @return array<string, array{encaisse: float, commission: float, retraits_approuves: float, retraits_en_attente: float, disponible: float}> */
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

        $retraits = Retrait::query()
            ->where('organisateur_id', $organisateur->id)
            ->whereIn('statut', [RetraitStatut::APPROUVE->value, RetraitStatut::EN_ATTENTE->value])
            ->groupBy('devise', 'statut')
            ->selectRaw('devise, statut, SUM(montant) as total')
            ->get();

        $result = [];
        foreach (['CDF', 'USD'] as $devise) {
            $brut = (float) ($encaisse[$devise] ?? 0);
            $commission = round($brut * $rate, 2);
            $approuves = (float) $retraits->where('devise', $devise)->where('statut', RetraitStatut::APPROUVE)->sum('total');
            $attente = (float) $retraits->where('devise', $devise)->where('statut', RetraitStatut::EN_ATTENTE)->sum('total');

            $result[$devise] = [
                'encaisse' => $brut,
                'commission' => $commission,
                'retraits_approuves' => $approuves,
                'retraits_en_attente' => $attente,
                'disponible' => round(max(0, $brut - $commission - $approuves - $attente), 2),
            ];
        }

        return $result;
    }
}
