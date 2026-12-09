<?php

namespace App\Http\Controllers\Web\Organisateur;

use App\Enums\RetraitStatut;
use App\Http\Controllers\Controller;
use App\Http\Requests\Retrait\StoreRetraitRequest;
use App\Models\Retrait;
use App\Services\OrganisateurBalanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RetraitController extends Controller
{
    public function index(Request $request, OrganisateurBalanceService $balances): View
    {
        $organisateur = $request->user()->organisateur;
        abort_unless($organisateur, 403);

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'statut' => ['nullable', Rule::in(array_column(RetraitStatut::cases(), 'value'))],
            'devise' => ['nullable', Rule::in(['CDF', 'USD'])],
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date', 'after_or_equal:date_debut'],
        ]);
        $search = trim($validated['q'] ?? '');
        $status = $validated['statut'] ?? '';
        $query = Retrait::where('organisateur_id', $organisateur->id)
            ->when($search !== '', fn ($q) => $q->where(fn ($retraits) => $retraits
                ->where('nom_detenteur', 'like', "%{$search}%")
                ->orWhere('reference_paiement', 'like', "%{$search}%")
                ->orWhere('motif_refus', 'like', "%{$search}%")))
            ->when($status !== '', fn ($q) => $q->where('statut', $status))
            ->when(isset($validated['devise']), fn ($q) => $q->where('devise', $validated['devise']))
            ->when(isset($validated['date_debut']), fn ($q) => $q->whereDate('created_at', '>=', $validated['date_debut']))
            ->when(isset($validated['date_fin']), fn ($q) => $q->whereDate('created_at', '<=', $validated['date_fin']));

        return view('retraits.index', [
            'retraits' => $query->latest()->paginate(15)->withQueryString(),
            'soldes' => $balances->forOrganisateur($organisateur),
            'commission' => (float) config('kimia.commission_rate'),
            'search' => $search,
            'status' => $status,
            'dateDebut' => $validated['date_debut'] ?? '',
            'dateFin' => $validated['date_fin'] ?? '',
        ]);
    }

    public function store(StoreRetraitRequest $request, OrganisateurBalanceService $balances): RedirectResponse
    {
        $organisateur = $request->user()->organisateur;
        $v = $request->validated();

        // Verrou applicatif : deux demandes simultanées ne peuvent pas dépasser le solde.
        return Cache::lock('retrait-organisateur-'.$organisateur->id, 10)->block(5, function () use ($organisateur, $v, $balances) {
            $disponible = $balances->forOrganisateur($organisateur)[$v['devise']]['disponible'] ?? 0;

            if ((float) $v['montant'] > $disponible) {
                throw ValidationException::withMessages([
                    'montant' => 'Montant supérieur au solde disponible ('.\App\Enums\Devise::from($v['devise'])->format($disponible).').',
                ]);
            }

            Retrait::create([
                'organisateur_id' => $organisateur->id,
                'nom_detenteur' => $v['nom_detenteur'],
                'montant' => $v['montant'],
                'devise' => $v['devise'],
                'motif' => $v['motif'] ?? null,
                'date' => now(),
                'statut' => RetraitStatut::EN_ATTENTE,
            ]);

            return back()->with('success', 'Demande de retrait envoyée. Elle sera traitée par l\'équipe Kimia Ticket.');
        });
    }
}
