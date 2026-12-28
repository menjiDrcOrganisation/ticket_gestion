<?php

namespace App\Http\Controllers\Web\Organisateur;

use App\Enums\BilletStatut;
use App\Enums\TransactionStatut;
use App\Http\Controllers\Controller;
use App\Models\Billet;
use App\Models\Evenement;
use App\Models\Transaction;
use App\Services\TicketPdfService;
use App\Services\TicketPurchaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class BilletController extends Controller
{
    /** Ventes de l'organisateur : filtres, recherche et pagination en SQL (plus de pagination en mémoire). */
    public function index(Request $request): View
    {
        $organisateur = $request->user()->organisateur;
        abort_unless($organisateur, 403);

        $evenements = Evenement::where('organisateur_id', $organisateur->id)->orderByDesc('date_debut')->get(['id', 'nom']);
        $eventIds = $evenements->pluck('id')->all();
        $selectedEventId = in_array((int) $request->query('event_id'), $eventIds, true) ? (int) $request->query('event_id') : 0;
        $perPage = in_array((int) $request->query('per_page'), [10, 25, 50, 100], true) ? (int) $request->query('per_page') : 25;
        $search = trim((string) $request->query('q', ''));

        $query = Billet::query()
            ->with(['evenement:id,nom', 'type_billet:id,nom_type', 'transaction'])
            ->whereIn('evenement_id', $selectedEventId ? [$selectedEventId] : $eventIds)
            ->when($search !== '', fn ($q) => $q->where(fn ($s) => $s->where('nom_auteur', 'like', "%{$search}%")
                ->orWhere('code_billet', 'like', "%{$search}%")
                ->orWhere('numero', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->when(BilletStatut::tryFrom((string) $request->query('statut')), fn ($q) => $q->where('statut', $request->query('statut')))
            ->when($request->filled('type'), fn ($q) => $q->where('type_billet_id', (int) $request->query('type')));

        $totaux = Transaction::whereIn('evenement_id', $selectedEventId ? [$selectedEventId] : $eventIds)
            ->whereIn('statut', TransactionStatut::paidValues())
            ->groupBy('devise')->selectRaw('devise, SUM(montant) as total, SUM(nombre_billet) as billets')->get()->keyBy('devise');

        return view('organisateurs.ventes', [
            'billets' => $query->latest('date_achat')->paginate($perPage)->withQueryString(),
            'evenements' => $evenements,
            'selectedEventId' => $selectedEventId,
            'totaux' => $totaux,
            'types' => \App\Models\TypeBillet::whereIn('id', \App\Models\EvenementTypeBillet::whereIn('evenement_id', $eventIds)->pluck('type_billet_id'))->orderBy('nom_type')->get(),
            'search' => $search,
            'perPage' => $perPage,
        ]);
    }

    /** Annulation d'un billet (dev) : places remises en stock, trace dans le journal de la transaction. */
    public function annuler(Request $request, Billet $billet, \App\Services\AnnulationBilletService $service): RedirectResponse
    {
        if ($billet->entreesConsommees() > 0) {
            return back()->with('error', 'Ce billet a déjà été utilisé à l\'entrée : il ne peut plus être annulé.');
        }
        $this->authorize('cancel', $billet);

        if (! $service->annuler($billet)) {
            return back()->with('error', 'Ce billet est déjà annulé ou vient d\'être utilisé à l\'entrée.');
        }

        $billet->transaction?->log('billet_annule', 'Billet '.$billet->code_billet.' annulé, '.$billet->quantite.' place(s) remise(s) en vente.',
            ['motif' => $request->input('motif')], $request->user());

        return back()->with('success', 'Billet annulé : les places sont de nouveau disponibles à la vente.');
    }

    public function regenerer(Billet $billet, TicketPdfService $pdf): RedirectResponse
    {
        $this->authorize('regenerate', $billet);

        try {
            $pdf->regenerate($billet);
            $billet->transaction?->log('ticket_generated', 'Billet PDF régénéré manuellement', [], request()->user());

            return back()->with('success', 'Billet régénéré.');
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'La génération du billet a échoué.');
        }
    }

    public function renvoyer(Request $request, Billet $billet, TicketPurchaseService $purchase): RedirectResponse
    {
        $this->authorize('resend', $billet);
        $v = $request->validate(['email' => 'nullable|email:rfc|max:190']);

        $tx = $billet->transaction;
        if (! $tx || ! $tx->isPaid()) {
            return back()->with('error', 'Aucun paiement confirmé pour ce billet.');
        }

        return $purchase->envoyerBillet($tx, $v['email'] ?? null)
            ? back()->with('success', 'Billet renvoyé à '.$tx->fresh()->email_client.'.')
            : back()->with('error', 'Aucune adresse email : saisissez-en une.');
    }

    public function pdf(Billet $billet, TicketPdfService $pdf)
    {
        $this->authorize('view', $billet);

        if (! $billet->billetImage || ! Storage::disk('public')->exists($billet->billetImage)) {
            $pdf->regenerate($billet);
            $billet->refresh();
        }

        return Storage::disk('public')->response($billet->billetImage, $billet->pdfFilename(), ['Content-Type' => 'application/pdf']);
    }
}
