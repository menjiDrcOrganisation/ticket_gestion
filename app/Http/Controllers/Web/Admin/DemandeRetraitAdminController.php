<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\Devise;
use App\Enums\RetraitStatut;
use App\Http\Controllers\Controller;
use App\Models\Retrait;
use App\Services\OrganisateurBalanceService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DemandeRetraitAdminController extends Controller
{
    public function index(Request $request, OrganisateurBalanceService $balances): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('statut', '');

        $retraits = $this->filteredRetraits($request, $search, $status)
            ->latest()
            ->paginate(15)
            ->withQueryString();

        // Solde disponible de chaque organisateur concerné (pour décider en connaissance de cause)
        $soldes = $retraits->getCollection()->pluck('organisateur')->filter()->unique('id')
            ->mapWithKeys(fn ($o) => [$o->id => $balances->forOrganisateur($o)]);

        $stats = Retrait::groupBy('statut', 'devise')->selectRaw('statut, devise, COUNT(*) as n, SUM(montant) as total')->get();

        return view('dmd_retraits.index', [
            'retraits' => $retraits,
            'soldes' => $soldes,
            'stats' => $stats,
            'search' => $search,
            'status' => $status,
            'dateDebut' => $request->query('date_debut', ''),
            'dateFin' => $request->query('date_fin', ''),
        ]);
    }

    public function report(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('statut', '');
        $retraits = $this->filteredRetraits($request, $search, $status)->latest()->get();

        return view('reports.printable', [
            'title' => 'Rapport des demandes de retrait',
            'subtitle' => 'Demandes de retrait'.($search !== '' ? ' · recherche : '.$search : ''),
            'generatedAt' => now(),
            'backUrl' => route('dmd_retrait.index', $request->query()),
            'summary' => [
                'Demandes' => $retraits->count(),
                'En attente' => $retraits->where('statut', RetraitStatut::EN_ATTENTE)->count(),
                'Approuvées' => $retraits->where('statut', RetraitStatut::APPROUVE)->count(),
                'Refusées' => $retraits->where('statut', RetraitStatut::REFUSE)->count(),
            ],
            'sections' => [[
                'title' => null,
                'columns' => ['Organisateur', 'Bénéficiaire', 'Date', 'Montant', 'Devise', 'Statut', 'Référence de paiement'],
                'rows' => $retraits->map(fn (Retrait $retrait) => [
                    $retrait->organisateur?->user?->name,
                    $retrait->nom_detenteur,
                    $retrait->created_at?->format('d/m/Y H:i'),
                    $retrait->montant,
                    $retrait->devise,
                    $retrait->statut?->label(),
                    $retrait->reference_paiement,
                ])->all(),
            ]],
        ]);
    }

    private function filteredRetraits(Request $request, string $search, string $status): Builder
    {
        $request->validate([
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date', 'after_or_equal:date_debut'],
            'devise' => ['nullable', Rule::in(['CDF', 'USD'])],
        ]);

        return Retrait::query()->with(['organisateur.user', 'traitePar:id,name'])
            ->when($search !== '', fn ($q) => $q->where(fn ($s) => $s->where('nom_detenteur', 'like', "%{$search}%")
                ->orWhereHas('organisateur.user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))))
            ->when(RetraitStatut::tryFrom($status), fn ($q) => $q->where('statut', $status))
            ->when($request->filled('devise'), fn ($q) => $q->where('devise', $request->query('devise')))
            ->when($request->filled('date_debut'), fn ($q) => $q->whereDate('created_at', '>=', $request->query('date_debut')))
            ->when($request->filled('date_fin'), fn ($q) => $q->whereDate('created_at', '<=', $request->query('date_fin')));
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

        try {
            // Même verrou que la création d'une demande : le solde ne bouge pas entre le contrôle et l'approbation.
            $erreur = Cache::lock('retrait-organisateur-'.$retrait->organisateur_id, 10)
                ->block(5, fn () => $this->traiter($retrait, $v, $request, $balances));
        } catch (LockTimeoutException) {
            $erreur = 'Une autre opération est en cours pour cet organisateur. Réessayez dans un instant.';
        }

        if ($erreur !== null) {
            return back()->with('error', $erreur);
        }

        return back()->with('success', 'Demande de retrait '.RetraitStatut::from($v['statut'])->label().'.');
    }

    /** @return string|null motif du refus de traitement, null si la demande a été traitée */
    private function traiter(Retrait $retrait, array $v, Request $request, OrganisateurBalanceService $balances): ?string
    {
        return DB::transaction(function () use ($retrait, $v, $request, $balances): ?string {
            $retrait = Retrait::with('organisateur')->lockForUpdate()->findOrFail($retrait->id);

            if ($retrait->statut !== RetraitStatut::EN_ATTENTE) {
                return 'Cette demande a déjà été traitée.';
            }

            if ($v['statut'] === RetraitStatut::APPROUVE->value) {
                // Un remboursement a pu réduire le solde depuis la demande. Les demandes en attente (dont celle-ci)
                // sont déjà déduites du solde : on les réintègre pour ne juger que le montant demandé.
                $s = $balances->forOrganisateur($retrait->organisateur)[$retrait->devise];
                $retirable = round($s['solde'] + $s['retraits_en_attente'], 2);
                if ((float) $retrait->montant > $retirable) {
                    return 'Approbation impossible : le solde de l\'organisateur ne couvre plus ce montant ('.Devise::from($retrait->devise)->format(max(0, $retirable)).' retirables).';
                }
            }

            $retrait->update([
                'statut' => $v['statut'],
                'motif_refus' => $v['motif_refus'] ?? null,
                'reference_paiement' => $v['reference_paiement'] ?? null,
                'traite_par' => $request->user()->id,
                'traite_le' => now(),
            ]);

            return null;
        });
    }
}
