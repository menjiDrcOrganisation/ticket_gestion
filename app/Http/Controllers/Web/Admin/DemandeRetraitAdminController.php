<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\RetraitStatut;
use App\Http\Controllers\Controller;
use App\Models\Retrait;
use App\Services\OrganisateurBalanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DemandeRetraitAdminController extends Controller
{
    public function index(Request $request, OrganisateurBalanceService $balances): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('statut', '');

        $retraits = Retrait::query()->with(['organisateur.user', 'traitePar:id,name'])
            ->when($search !== '', fn ($q) => $q->where(fn ($s) => $s->where('nom_detenteur', 'like', "%{$search}%")
                ->orWhereHas('organisateur.user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))))
            ->when(RetraitStatut::tryFrom($status), fn ($q) => $q->where('statut', $status))
            ->when($request->filled('devise'), fn ($q) => $q->where('devise', $request->string('devise')))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        // Solde disponible de chaque organisateur concerné (pour décider en connaissance de cause)
        $soldes = $retraits->getCollection()->pluck('organisateur')->filter()->unique('id')
            ->mapWithKeys(fn ($o) => [$o->id => $balances->forOrganisateur($o)]);

        $stats = Retrait::groupBy('statut', 'devise')->selectRaw('statut, devise, COUNT(*) as n, SUM(montant) as total')->get();

        return view('dmd_retraits.index', compact('retraits', 'soldes', 'stats', 'search', 'status'));
    }

    public function updateStatut(Request $request, Retrait $retrait, OrganisateurBalanceService $balances): RedirectResponse
    {
        $v = $request->validate([
            'statut' => ['required', Rule::in([RetraitStatut::APPROUVE->value, RetraitStatut::REFUSE->value])],
            'motif_refus' => 'required_if:statut,refuse|nullable|string|max:500',
            'reference_paiement' => 'required_if:statut,approuve|nullable|string|max:120',
        ], [
            'motif_refus.required_if' => 'Indiquez le motif du refus (il est communiqué à l\'organisateur).',
            'reference_paiement.required_if' => 'Indiquez la référence du virement / transfert effectué.',
        ]);

        if ($retrait->statut !== RetraitStatut::EN_ATTENTE) {
            return back()->with('error', 'Cette demande a déjà été traitée.');
        }

        DB::transaction(function () use ($retrait, $v, $request) {
            $retrait->update([
                'statut' => $v['statut'],
                'motif_refus' => $v['motif_refus'] ?? null,
                'reference_paiement' => $v['reference_paiement'] ?? null,
                'traite_par' => $request->user()->id,
                'traite_le' => now(),
            ]);
        });

        return back()->with('success', 'Demande de retrait '.RetraitStatut::from($v['statut'])->label().'.');
    }
}
