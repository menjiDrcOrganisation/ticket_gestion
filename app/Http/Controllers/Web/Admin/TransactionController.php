<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\BilletStatut;
use App\Enums\Devise;
use App\Enums\TransactionStatut;
use App\Http\Controllers\Controller;
use App\Models\Billet;
use App\Models\Evenement;
use App\Models\Transaction;
use App\Services\TicketPurchaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TransactionController extends Controller
{
    public function __construct(private readonly TicketPurchaseService $purchase) {}

    public function index(Request $request): View
    {
        $query = $this->filteredTransactions($request);

        $totaux = (clone $query)->whereIn('statut', TransactionStatut::paidValues())
            ->groupBy('devise')->selectRaw('devise, SUM(montant) as total, COUNT(*) as n')->get()->keyBy('devise');

        return view('transactions.index', [
            'transactions' => $query->latest()->paginate(20)->withQueryString(),
            'totaux' => $totaux,
            'parPasserelle' => Transaction::encaissementsParPasserelle($query),
            'compteurs' => Transaction::groupBy('statut')->selectRaw('statut, COUNT(*) as n')->pluck('n', 'statut'),
            'evenements' => Evenement::withTrashed()->orderByDesc('date_debut')->get(['id', 'nom']),
        ]);
    }

    public function report(Request $request): View
    {
        $validated = $request->validate([
            'date_debut' => ['required', 'date'],
            'date_fin' => ['required', 'date', 'after_or_equal:date_debut'],
            'statut' => ['nullable', Rule::in(array_keys(TransactionStatut::options()))],
            'q' => ['nullable', 'string', 'max:191'],
            'evenement_id' => ['nullable', 'integer', 'exists:evenements,id'],
            'devise' => ['nullable', Rule::in(Devise::values())],
            'gateway' => ['nullable', Rule::in(['maishapay', 'flexpay'])],
        ], [
            'date_debut.required' => 'Choisissez la date de début du rapport.',
            'date_fin.required' => 'Choisissez la date de fin du rapport.',
            'date_fin.after_or_equal' => 'La date de fin doit être égale ou postérieure à la date de début.',
        ]);

        $transactions = $this->filteredTransactions($request)
            ->orderBy('created_at')
            ->get();

        $totaux = collect(Devise::cases())->mapWithKeys(function (Devise $devise) use ($transactions): array {
            $operations = $transactions->where('devise', $devise->value);

            return [$devise->value => [
                'count' => $operations->count(),
                'paid_count' => $operations->filter(fn (Transaction $transaction) => $transaction->isPaid())->count(),
                'paid' => $operations->filter(fn (Transaction $transaction) => $transaction->isPaid())->sum('montant'),
                'refund_count' => $operations->where('statut', TransactionStatut::REMBOURSE)->count(),
                'refunded' => $operations->where('statut', TransactionStatut::REMBOURSE)->sum('montant'),
            ]];
        });

        return view('transactions.report', [
            'transactions' => $transactions,
            'totaux' => $totaux,
            'parPasserelle' => Transaction::encaissementsParPasserelle($this->filteredTransactions($request)),
            'dateDebut' => $validated['date_debut'],
            'dateFin' => $validated['date_fin'],
            'generatedAt' => now(),
        ]);
    }

    private function filteredTransactions(Request $request): \Illuminate\Database\Eloquent\Builder
    {
        $query = Transaction::query()->with(['evenement:id,nom', 'typeBillet:id,nom_type', 'billet:id,code_billet']);

        if ($request->filled('statut') && TransactionStatut::tryFrom((string) $request->input('statut'))) {
            $query->where('statut', $request->input('statut'));
        }
        if ($request->filled('q')) {
            $q = trim((string) $request->input('q'));
            $query->where(fn ($s) => $s->where('reference', 'like', "%{$q}%")
                ->orWhere('numero_telephone', 'like', "%{$q}%")
                ->orWhere('nom_complet_client', 'like', "%{$q}%")
                ->orWhere('email_client', 'like', "%{$q}%")
                ->orWhereHas('billet', fn ($b) => $b->where('code_billet', 'like', "%{$q}%")));
        }
        if ($request->filled('evenement_id')) {
            $query->where('evenement_id', (int) $request->input('evenement_id'));
        }
        if ($request->filled('devise')) {
            $query->where('devise', $request->input('devise'));
        }
        if ($request->filled('gateway')) {
            $query->where('gateway', $request->input('gateway'));
        }
        if ($request->filled('date_debut')) {
            $query->whereDate('created_at', '>=', $request->input('date_debut'));
        }
        if ($request->filled('date_fin')) {
            $query->whereDate('created_at', '<=', $request->input('date_fin'));
        }

        return $query;
    }

    public function show(Transaction $transaction): View
    {
        $transaction->load(['evenement.organisateur.user', 'typeBillet', 'billet.scans.user', 'events.user', 'refundedBy']);

        return view('transactions.show', ['transaction' => $transaction]);
    }

    /** Vérifie l'état réel du paiement auprès de la passerelle. */
    public function reconcile(Transaction $transaction): RedirectResponse
    {
        $before = $transaction->statut;
        $transaction = $this->purchase->reconcile($transaction, 'admin');

        return back()->with(
            $transaction->statut !== $before ? 'success' : 'info',
            $transaction->statut !== $before ? 'Statut mis à jour : '.$transaction->statut->label() : 'Aucun changement confirmé par le fournisseur.'
        );
    }

    /**
     * Émet ou régénère le billet d'une commande PAYÉE (paiement confirmé sans billet, ou PDF manquant).
     * Ne crée jamais de billet pour une commande non payée.
     */
    public function forceGenerate(Transaction $transaction): RedirectResponse
    {
        if (! $transaction->isPaid()) {
            return back()->with('error', 'Impossible : le paiement de cette commande n\'est pas confirmé. Lancez d\'abord une vérification fournisseur.');
        }

        if (! $transaction->billet_id) {
            $this->purchase->confirmer($transaction, by: request()->user());

            return back()->with('success', 'Billet émis et envoyé.');
        }

        $ok = $this->purchase->genererPdf($transaction);

        return back()->with($ok ? 'success' : 'error', $ok ? 'Billet PDF régénéré.' : 'La génération a échoué : nouvelle tentative programmée.');
    }

    public function resendEmail(Request $request, Transaction $transaction): RedirectResponse
    {
        $v = $request->validate(['email' => 'nullable|email:rfc|max:190']);

        if (! $transaction->isPaid()) {
            return back()->with('error', 'Le billet ne peut être envoyé que pour une commande payée.');
        }

        $ok = $this->purchase->envoyerBillet($transaction, $v['email'] ?? null);
        $transaction->log('email_requested', 'Renvoi du billet demandé depuis le back-office', [], $request->user());

        return back()->with($ok ? 'success' : 'error', $ok ? 'Envoi du billet programmé.' : 'Aucune adresse email pour cette commande.');
    }

    /**
     * Enregistre un remboursement effectué HORS plateforme (Mobile Money, espèces…).
     * Aucun remboursement n'est déclenché chez le fournisseur : l'action le dit clairement,
     * exige une référence et un motif, annule le billet et remet les places en vente.
     */
    public function markAsRefunded(Request $request, Transaction $transaction): RedirectResponse
    {
        $v = $request->validate([
            'refund_reference' => 'required|string|max:120',
            'refund_reason' => 'required|string|max:500',
            'remettre_en_vente' => 'nullable|boolean',
            'confirmation' => ['required', Rule::in([$transaction->reference])],
        ], [
            'confirmation.in' => 'Recopiez exactement la référence de la commande pour confirmer.',
        ]);

        // Contrôles sous verrou : ni double remboursement, ni remboursement d'un billet scanné au même instant.
        $erreur = DB::transaction(function () use ($transaction, $v, $request): ?string {
            $transaction = Transaction::lockForUpdate()->findOrFail($transaction->id);
            if (! $transaction->isPaid()) {
                return 'Seule une commande payée peut être marquée comme remboursée.';
            }

            $billet = $transaction->billet_id ? Billet::withTrashed()->lockForUpdate()->find($transaction->billet_id) : null;
            if ($billet && $billet->entreesConsommees() > 0) {
                return 'Remboursement refusé : '.$billet->entreesConsommees().' entrée(s) déjà utilisée(s) au scan.';
            }

            // Billet déjà annulé : ses places ont été remises en vente à ce moment-là.
            $remettreEnVente = $request->boolean('remettre_en_vente') && ! $billet?->estAnnule();

            $transaction->update([
                'statut' => TransactionStatut::REMBOURSE,
                'refunded_at' => now(),
                'refunded_by' => $request->user()->id,
                'refund_reference' => $v['refund_reference'],
                'refund_reason' => $v['refund_reason'],
            ]);

            $billet?->update(['statut' => BilletStatut::ANNULE, 'quantite_fictif' => 0]);

            if ($remettreEnVente) {
                $transaction->evenement?->tarifs()->where('type_billet_id', $transaction->type_billet_id)
                    ->lockForUpdate()->first()?->increment('nombre_billet', (int) $transaction->nombre_billet);
            }

            $transaction->log('refunded', 'Remboursement hors plateforme enregistré (réf. '.$v['refund_reference'].') — billet annulé', [
                'motif' => $v['refund_reason'],
                'places_remises_en_vente' => $remettreEnVente,
            ], $request->user());

            return null;
        });

        if ($erreur !== null) {
            return back()->with('error', $erreur);
        }

        return back()->with('success', 'Remboursement enregistré. Le billet est désormais refusé au scan.');
    }
}
