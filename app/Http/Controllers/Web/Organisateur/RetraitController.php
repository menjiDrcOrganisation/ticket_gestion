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
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RetraitController extends Controller
{
    public function index(Request $request, OrganisateurBalanceService $balances): View
    {
        $organisateur = $request->user()->organisateur;
        abort_unless($organisateur, 403);

        return view('retraits.index', [
            'retraits' => Retrait::where('organisateur_id', $organisateur->id)->latest()->paginate(15),
            'soldes' => $balances->forOrganisateur($organisateur),
            'commission' => (float) config('kimia.commission_rate'),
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
