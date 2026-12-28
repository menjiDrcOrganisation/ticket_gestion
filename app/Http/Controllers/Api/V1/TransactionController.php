<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\InitierTransactionRequest;
use App\Models\Transaction;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\TicketPurchaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Processus d'achat officiel (le seul) :
 * initier → valider-paiement → callback / réconciliation → confirmation → téléchargement / email.
 */
class TransactionController extends Controller
{
    public function __construct(private readonly TicketPurchaseService $purchase) {}

    /** Moyens de paiement proposés aux acheteurs (réglés dans le back-office › Paiement). */
    public function passerelles(PaymentGatewayManager $gateways): JsonResponse
    {
        return response()->json([
            'status' => true,
            'defaut' => $gateways->defaultName(),
            'passerelles' => array_map(fn (string $code) => [
                'code' => $code,
                'libelle' => PaymentGatewayManager::label($code),
                'defaut' => $code === $gateways->defaultName(),
            ], $gateways->enabled()),
        ]);
    }

    public function initier(InitierTransactionRequest $request): JsonResponse
    {
        $transaction = $this->purchase->initier($request->validated());
        $rejouee = ! $transaction->wasRecentlyCreated;

        // Même clé d'idempotence : on renvoie la commande existante, sans nouvelle réservation.
        return response()->json([
            'status' => true,
            'message' => $rejouee
                ? 'Commande déjà créée pour cette demande.'
                : 'Commande créée. Places réservées '.config('kimia.reservation_minutes').' minutes.',
            'transaction' => $this->recap($transaction),
        ], $rejouee ? 200 : 201, $rejouee ? ['Idempotent-Replayed' => 'true'] : []);
    }

    public function recapitulatif(string $reference): JsonResponse
    {
        $transaction = $this->find($reference);

        return response()->json([
            'status' => true,
            'transaction' => $this->recap($transaction),
            'can_pay' => ($transaction->statut->isPending() || $transaction->statut->value === 'echoue')
                && ! $transaction->enControle()
                && ! $transaction->expires_at?->isPast()
                && $transaction->hasReservedStock(),
        ]);
    }

    public function validerPaiement(string $reference): JsonResponse
    {
        $result = $this->purchase->demarrerPaiement($reference);

        return response()->json($result['body'], $result['status']);
    }

    public function callback(Request $request, ?string $gateway = null): JsonResponse
    {
        $result = $this->purchase->handleCallback($request, $gateway);

        return response()->json($result['body'], $result['status']);
    }

    public function confirmation(string $reference): JsonResponse
    {
        $transaction = $this->find($reference);

        // Le client interroge cette route en attendant : on relance une vérification si le callback tarde.
        // Au plus une interrogation du fournisseur toutes les 15 s par commande, quel que soit le rythme du front.
        if ($transaction->statut->value === 'paiement_en_cours' && $transaction->payment_started_at?->lt(now()->subSeconds(30))
            && Cache::add('paiement:confirmation:'.$transaction->id, true, 15)) {
            $transaction = $this->purchase->reconcile($transaction, 'confirmation');
        }

        $billet = $transaction->billet;

        return response()->json([
            'status' => true,
            'numero_commande' => $transaction->reference,
            'statut' => $transaction->statut->value,
            'statut_libelle' => $transaction->statut->label(),
            'paye' => $transaction->isPaid(),
            // Paiement reçu mais incohérent : le client ne doit surtout pas repayer.
            'en_controle' => $transaction->enControle(),
            'email_envoye' => (bool) $transaction->ticket_email_sent_at,
            'code_billet' => $transaction->isPaid() ? $billet?->code_billet : null,
            'download_url' => $transaction->isPaid() && $billet?->billetImage
                ? route('transactions.download', ['reference' => $transaction->reference])
                : null,
            'billet_url' => $transaction->isPaid() && $billet
                ? URL::signedRoute('billets.public', ['code' => $billet->code_billet])
                : null,
        ]);
    }

    /** Le client peut demander l'envoi (ou le renvoi) du billet à son adresse email. */
    public function envoyerEmail(Request $request, string $reference): JsonResponse
    {
        $data = $request->validate(['email' => 'required|email:rfc|max:190']);
        $transaction = $this->find($reference);

        if (! $transaction->isPaid()) {
            return response()->json(['status' => false, 'message' => 'Paiement non confirmé.'], 422);
        }

        if ($transaction->ticket_email_attempts >= 5) {
            return response()->json(['status' => false, 'message' => 'Nombre maximal d\'envois atteint. Contacte le support.'], 429);
        }

        $this->purchase->envoyerBillet($transaction, $data['email']);

        return response()->json(['status' => true, 'message' => 'Ton billet part à '.$data['email'].'.']);
    }

    public function telechargerBillet(string $reference)
    {
        $transaction = $this->find($reference);
        $billet = $transaction->billet;

        if (! $transaction->isPaid() || ! $billet) {
            return response()->json(['status' => false, 'message' => 'Paiement non confirmé.'], 422);
        }

        if (! $billet->billetImage || ! Storage::disk('public')->exists($billet->billetImage)) {
            $this->purchase->genererPdf($transaction);
            $billet->refresh();
        }

        if (! $billet->billetImage || ! Storage::disk('public')->exists($billet->billetImage)) {
            return response()->json(['status' => false, 'message' => 'Billet en cours de génération. Réessaie dans une minute.'], 409);
        }

        return Storage::disk('public')->download($billet->billetImage, $billet->pdfFilename());
    }

    private function find(string $reference): Transaction
    {
        return Transaction::with(['evenement', 'typeBillet', 'billet'])->where('reference', $reference)->firstOr(
            fn () => abort(response()->json(['status' => false, 'message' => 'Transaction introuvable.'], 404))
        );
    }

    private function recap(Transaction $transaction): array
    {
        $transaction->loadMissing(['evenement', 'typeBillet']);

        return [
            'reference' => $transaction->reference,
            'statut' => $transaction->statut->value,
            'statut_libelle' => $transaction->statut->label(),
            'nom_complet_client' => $transaction->nom_complet_client,
            'email_client' => $transaction->email_client,
            'service' => $transaction->methode_paiement,
            'expires_at' => $transaction->expires_at?->toIso8601String(),
            'billet' => [
                'evenement' => $transaction->evenement?->nom,
                'type' => $transaction->typeBillet?->nom_type,
                'quantite' => $transaction->nombre_billet,
                'prix_unitaire' => (float) $transaction->montant_unitaire,
                'devise' => $transaction->devise,
                'montant_total' => (float) $transaction->montant,
                'montant_formate' => $transaction->montantFormate(),
            ],
        ];
    }
}
