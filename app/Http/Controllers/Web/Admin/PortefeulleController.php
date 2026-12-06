<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\TransactionStatut;
use App\Http\Controllers\Controller;
use App\Models\Organisateur;
use App\Models\Transaction;
use App\Services\OrganisateurBalanceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Portefeuilles : encaissements par événement et soldes par organisateur, devise par devise. */
class PortefeulleController extends Controller
{
    public function showMontantEvent(Request $request, OrganisateurBalanceService $balances): View
    {
        $search = trim((string) $request->query('q', ''));
        $organisateurSearch = trim((string) $request->query('organisateur_q', ''));

        $ventes = $this->ventesParEvenement($request, $search);
        $parEvenement = (clone $ventes)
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
            ->when($organisateurSearch !== '', fn ($query) => $query->whereHas('user', fn ($user) => $user
                ->where('name', 'like', "%{$organisateurSearch}%")->orWhere('email', 'like', "%{$organisateurSearch}%")))
            ->latest()
            ->paginate(15, ['*'], 'organisateurs_page')
            ->withQueryString()
            ->through(fn ($organisateur) => [
                'organisateur' => $organisateur,
                'soldes' => $balances->forOrganisateur($organisateur),
            ]);

        $totaux = (clone $ventes)
            ->groupBy('transactions.devise')
            ->selectRaw('transactions.devise as devise, SUM(transactions.montant) as total')
            ->pluck('total', 'devise');

        return view('portefeulle.index', [
            'parEvenement' => $parEvenement,
            'organisateurs' => $organisateurs,
            'totaux' => $totaux,
            'commission' => (float) config('kimia.commission_rate'),
            'search' => $search,
            'organisateurSearch' => $organisateurSearch,
            'dateDebut' => $request->query('date_debut', ''),
            'dateFin' => $request->query('date_fin', ''),
        ]);
    }

    public function report(Request $request, OrganisateurBalanceService $balances): View
    {
        $search = trim((string) $request->query('q', ''));
        $organisateurSearch = trim((string) $request->query('organisateur_q', ''));
        $ventes = $this->ventesParEvenement($request, $search)
            ->groupBy('evenements.id', 'evenements.nom', 'evenements.date_debut', 'evenements.statut')
            ->selectRaw("evenements.id, evenements.nom, evenements.date_debut, evenements.statut as evenement_statut,
                SUM(CASE WHEN transactions.devise = 'CDF' THEN transactions.montant ELSE 0 END) as cdf,
                SUM(CASE WHEN transactions.devise = 'USD' THEN transactions.montant ELSE 0 END) as usd,
                SUM(transactions.nombre_billet) as billets")
            ->orderByDesc('evenements.date_debut')
            ->get();

        $organisateurs = Organisateur::with('user:id,name,email')
            ->when($organisateurSearch !== '', fn ($query) => $query->whereHas('user', fn ($user) => $user
                ->where('name', 'like', "%{$organisateurSearch}%")->orWhere('email', 'like', "%{$organisateurSearch}%")))
            ->get()
            ->map(fn ($organisateur) => ['organisateur' => $organisateur, 'soldes' => $balances->forOrganisateur($organisateur)])
            ->filter(fn ($row) => $row['soldes']['CDF']['encaisse'] > 0 || $row['soldes']['USD']['encaisse'] > 0)
            ->values()
            ->map(fn ($row) => [
                $row['organisateur']->user?->name,
                $row['organisateur']->user?->email,
                \App\Enums\Devise::CDF->format($row['soldes']['CDF']['encaisse']),
                \App\Enums\Devise::CDF->format($row['soldes']['CDF']['disponible']),
                \App\Enums\Devise::USD->format($row['soldes']['USD']['encaisse']),
                \App\Enums\Devise::USD->format($row['soldes']['USD']['disponible']),
            ])->all();

        $debut = $request->query('date_debut');
        $fin = $request->query('date_fin');
        $periode = $debut || $fin
            ? ' · période '.($debut ? \Illuminate\Support\Carbon::parse($debut)->format('d/m/Y') : 'sans début')
                .' au '.($fin ? \Illuminate\Support\Carbon::parse($fin)->format('d/m/Y') : 'sans fin')
            : ' · toutes périodes';

        return view('reports.printable', [
            'title' => 'Rapport des portefeuilles',
            'subtitle' => 'Encaissements confirmés'.$periode.($search !== '' ? ' · événement : '.$search : '')
                .($organisateurSearch !== '' ? ' · organisateur : '.$organisateurSearch : ''),
            'generatedAt' => now(),
            'backUrl' => route('portefeulle.showMontantEvent', $request->query()),
            'summary' => [
                'Événements encaissés' => $ventes->count(),
                'Total CDF' => \App\Enums\Devise::CDF->format($ventes->sum('cdf')),
                'Total USD' => \App\Enums\Devise::USD->format($ventes->sum('usd')),
            ],
            'sections' => [
                [
                    'title' => 'Soldes des organisateurs (instantané)',
                    'columns' => ['Organisateur', 'E-mail', 'Encaissé CDF', 'Disponible CDF', 'Encaissé USD', 'Disponible USD'],
                    'rows' => $organisateurs,
                ],
                [
                    'title' => 'Encaissements par événement',
                    'columns' => ['Événement', 'Date', 'Statut', 'Billets', 'CDF', 'USD'],
                    'rows' => $ventes->map(fn ($vente) => [
                        $vente->nom,
                        \Illuminate\Support\Carbon::parse($vente->date_debut)->format('d/m/Y'),
                        $vente->evenement_statut,
                        $vente->billets,
                        \App\Enums\Devise::CDF->format($vente->cdf),
                        \App\Enums\Devise::USD->format($vente->usd),
                    ])->all(),
                ],
            ],
        ]);
    }

    private function ventesParEvenement(Request $request, string $search): Builder
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'organisateur_q' => ['nullable', 'string', 'max:120'],
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date', 'after_or_equal:date_debut'],
        ]);

        return Transaction::query()
            ->join('evenements', 'evenements.id', '=', 'transactions.evenement_id')
            ->whereIn('transactions.statut', TransactionStatut::paidValues())
            ->when($search !== '', fn ($q) => $q->where('evenements.nom', 'like', "%{$search}%"))
            ->when($request->filled('date_debut'), fn ($q) => $q->whereDate('transactions.created_at', '>=', $request->query('date_debut')))
            ->when($request->filled('date_fin'), fn ($q) => $q->whereDate('transactions.created_at', '<=', $request->query('date_fin')));
    }
}
