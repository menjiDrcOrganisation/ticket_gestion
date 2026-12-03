<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\TransactionStatut;
use App\Http\Controllers\Controller;
use App\Models\Organisateur;
use App\Models\Transaction;
use App\Services\OrganisateurBalanceService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Portefeuilles : encaissements par événement et soldes par organisateur, devise par devise. */
class PortefeulleController extends Controller
{
    public function showMontantEvent(Request $request, OrganisateurBalanceService $balances): View
    {
        $search = trim((string) $request->query('q', ''));

        $parEvenement = Transaction::query()
            ->join('evenements', 'evenements.id', '=', 'transactions.evenement_id')
            ->whereIn('transactions.statut', TransactionStatut::paidValues())
            ->when($search !== '', fn ($q) => $q->where('evenements.nom', 'like', "%{$search}%"))
            ->groupBy('evenements.id', 'evenements.nom', 'evenements.date_debut', 'evenements.statut')
            ->selectRaw("evenements.id, evenements.nom, evenements.date_debut, evenements.statut as evenement_statut,
                SUM(CASE WHEN transactions.devise = 'CDF' THEN transactions.montant ELSE 0 END) as cdf,
                SUM(CASE WHEN transactions.devise = 'USD' THEN transactions.montant ELSE 0 END) as usd,
                SUM(transactions.nombre_billet) as billets")
            ->orderByDesc('evenements.date_debut')
            ->paginate(15, ['*'], 'evenements_page')
            ->withQueryString();

        $organisateurs = Organisateur::with('user:id,name,email')
            ->whereHas('transactions', fn ($query) => $query
                ->whereIn('transactions.statut', TransactionStatut::paidValues())
                ->where('transactions.montant', '>', 0))
            ->latest()
            ->paginate(15, ['*'], 'organisateurs_page')
            ->withQueryString()
            ->through(fn ($organisateur) => [
                'organisateur' => $organisateur,
                'soldes' => $balances->forOrganisateur($organisateur),
            ]);

        $totaux = Transaction::whereIn('statut', TransactionStatut::paidValues())
            ->groupBy('devise')->selectRaw('devise, SUM(montant) as total')->pluck('total', 'devise');

        return view('portefeulle.index', [
            'parEvenement' => $parEvenement,
            'organisateurs' => $organisateurs,
            'totaux' => $totaux,
            'commission' => (float) config('kimia.commission_rate'),
            'search' => $search,
        ]);
    }
}
