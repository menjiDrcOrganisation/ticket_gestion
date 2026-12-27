<?php

namespace App\Http\Controllers\Web\Shared;

use App\Enums\TransactionStatut;
use App\Http\Controllers\Controller;
use App\Models\Evenement;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EvenementRapportController extends Controller
{
    public function download(Request $request, Evenement $evenement): Response
    {
        $user = $request->user();

        if ($user->role === 'organisateur') {
            abort_unless(
                $evenement->organisateur_id === $user->organisateur?->id,
                403,
                'Vous ne pouvez consulter que les rapports de vos événements.'
            );
        }

        $evenement->load(['organisateur.user', 'typeEvenement', 'tarifs.typeBillet', 'ressource']);

        $transactions = $evenement->transactions()
            ->with(['typeBillet:id,nom_type', 'billet:id,code_billet'])
            ->latest('created_at')
            ->get();

        $paidStatuses = TransactionStatut::paidValues();
        $paidTransactions = $transactions->whereIn('statut', $paidStatuses);

        $reservations = $transactions
            ->whereIn('statut', [
                TransactionStatut::EN_ATTENTE->value,
                TransactionStatut::PAIEMENT_EN_COURS->value,
            ])
            ->whereNull('stock_released_at');

        $pendingStatuses = [
            TransactionStatut::EN_ATTENTE->value,
            TransactionStatut::PAIEMENT_EN_COURS->value,
        ];

        $initiales = (int) $evenement->tarifs->sum(
            fn ($tarif) => (int) ($tarif->quantite_initiale ?? $tarif->nombre_billet)
        );
        $restantes = (int) $evenement->tarifs->sum('nombre_billet');

        $filename = 'rapport_evenement_'.$evenement->id.'_'.now()->format('Y-m-d_His').'.pdf';

        $pdf = Pdf::loadView('evenements.rapport-pdf', [
            'evenement' => $evenement,
            'transactions' => $transactions,
            'reservations' => $reservations,
            'pendingStatuses' => $pendingStatuses,
            'billetsVendus' => (int) $paidTransactions->sum('nombre_billet'),
            'billetsRestants' => $restantes,
            'billetsReservationnes' => (int) $reservations->sum('nombre_billet'),
            'placesInitiales' => $initiales,
            'ventesCDF' => (float) $paidTransactions->where('devise', 'CDF')->sum('montant'),
            'ventesUSD' => (float) $paidTransactions->where('devise', 'USD')->sum('montant'),
            'generatedAt' => now(),
        ])
            ->setPaper('a4', 'landscape')
            ->setOption(['isRemoteEnabled' => false, 'isFontSubsettingEnabled' => true, 'defaultFont' => 'Inter']);

        return $pdf->download($filename);
    }
}
