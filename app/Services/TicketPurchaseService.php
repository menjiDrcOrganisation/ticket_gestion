<?php

namespace App\Services;

use App\Enums\BilletStatut;
use App\Enums\TransactionStatut;
use App\Exceptions\PurchaseException;
use App\Jobs\RegenerateTicketPdfJob;
use App\Jobs\SendTicketEmailJob;
use App\Models\Billet;
use App\Models\Evenement;
use App\Models\EvenementTypeBillet;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Payments\FlexPayGateway;
use App\Services\Payments\MaishaPayGateway;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Payments\PaymentVerification;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Processus d'achat officiel et unique de Kimia Tickets.
 *
 *  1. initier()          : contrôle de l'événement, réservation du stock, création de la transaction
 *  2. demarrerPaiement() : push Mobile Money via la passerelle (MaishaPay, FlexPay…)
 *  3. handleCallback()   : callback authentifié → confirmation auprès du fournisseur (reconcile)
 *  4. confirmer()        : création idempotente du billet, PDF, envoi par email
 *
 * Les places sont réservées dès l'initiation et libérées si le paiement échoue ou expire.
 */
class TicketPurchaseService
{
    public function __construct(
        private readonly ExchangeRateService $exchangeRate,
        private readonly PaymentGatewayManager $gateways,
        private readonly TicketPdfService $pdf,
    ) {}

    // ------------------------------------------------------------------ 1. Initiation

    public function initier(array $data): Transaction
    {
        $quantite = (int) $data['nombre_reel'];
        $gatewayName = $data['passerelle'] ?? $this->gateways->defaultName();

        $cle = $data['idempotency_key'] ?? null;

        if ($cle && $existante = Transaction::where('idempotency_key', $cle)->first()) {
            return $this->rejouer($existante, $data);
        }

        if (! in_array($gatewayName, $this->gateways->enabled(), true)) {
            throw new PurchaseException("Ce moyen de paiement n'est pas disponible actuellement.", 422, 'gateway_disabled');
        }

        try {
            return $this->creerCommande($data, $quantite, $gatewayName, $cle);
        } catch (UniqueConstraintViolationException $e) {
            // Deux requêtes simultanées avec la même clé : la contrainte UNIQUE a départagé, la seconde est annulée.
            $existante = $cle ? Transaction::where('idempotency_key', $cle)->first() : null;
            if (! $existante) {
                throw $e;
            }

            return $this->rejouer($existante, $data);
        }
    }

    /** Une même clé d'idempotence renvoie la même commande, à condition que la demande soit identique. */
    private function rejouer(Transaction $existante, array $data): Transaction
    {
        $identique = (int) $existante->evenement_id === (int) $data['id_evenement']
            && (int) $existante->type_billet_id === (int) $data['type_billet']
            && (int) $existante->nombre_billet === (int) $data['nombre_reel']
            && (string) $existante->numero_telephone === (string) $data['numero_client']
            && strtoupper((string) $existante->devise) === strtoupper((string) $data['devise'])
            && strtoupper((string) $existante->methode_paiement) === strtoupper((string) $data['service']);

        if (! $identique) {
            throw new PurchaseException('Cette clé d\'idempotence a déjà servi pour une autre commande.', 422, 'idempotency_conflict');
        }

        return $existante;
    }

    private function creerCommande(array $data, int $quantite, string $gatewayName, ?string $cle): Transaction
    {
        return DB::transaction(function () use ($data, $quantite, $gatewayName, $cle) {
            /** @var Evenement|null $evenement */
            $evenement = Evenement::lockForUpdate()->find($data['id_evenement']);

            if (! $evenement) {
                throw new PurchaseException('Événement introuvable.', 404, 'event_not_found');
            }

            // Sous le verrou de l'événement : une requête concurrente avec la même clé a pu passer avant nous.
            if ($cle && $existante = Transaction::where('idempotency_key', $cle)->first()) {
                return $this->rejouer($existante, $data);
            }
            if (! $evenement->canSell()) {
                throw new PurchaseException(
                    $evenement->statut?->canSell() ? 'La vente est terminée pour cet événement.' : 'La vente est '.mb_strtolower($evenement->statut?->label() ?? 'fermée').' pour cet événement.',
                    422,
                    'sales_closed'
                );
            }

            /** @var EvenementTypeBillet|null $tarif */
            $tarif = EvenementTypeBillet::with('typeBillet')
                ->where('evenement_id', $evenement->id)
                ->where('type_billet_id', $data['type_billet'])
                ->lockForUpdate()
                ->first();

            if (! $tarif) {
                throw new PurchaseException('Catégorie de billet introuvable pour cet événement.', 404, 'ticket_type_not_found');
            }
            if (! $tarif->typeBillet?->actif) {
                throw new PurchaseException('Cette catégorie de billet n’est plus disponible.', 422, 'ticket_type_revoked');
            }
            if ($tarif->nombre_billet < $quantite) {
                throw new PurchaseException(
                    $tarif->nombre_billet > 0 ? "Plus que {$tarif->nombre_billet} places dans cette catégorie." : 'Cette catégorie est épuisée.',
                    422,
                    'sold_out'
                );
            }

            $unitaire = round($this->exchangeRate->convert((float) $tarif->prix_unitaire, (string) $tarif->devise, $data['devise']), 2);
            $total = round($unitaire * $quantite, 2);

            $tarif->decrement('nombre_billet', $quantite);

            $transaction = Transaction::create([
                'reference' => $this->generateReference(),
                'idempotency_key' => $cle,
                'montant' => $total,
                'montant_unitaire' => $unitaire,
                'nombre_billet' => $quantite,
                'numero_telephone' => $data['numero_client'],
                'nom_complet_client' => $data['nom_complet_client'],
                'email_client' => $data['email_client'] ?? null,
                'statut' => TransactionStatut::EN_ATTENTE,
                'type' => 'paiement',
                'methode_paiement' => strtoupper((string) $data['service']),
                'gateway' => $gatewayName,
                'devise' => $data['devise'],
                'description' => 'Achat billet '.$evenement->nom,
                'evenement_id' => $evenement->id,
                'type_billet_id' => $tarif->type_billet_id,
                'expires_at' => now()->addMinutes((int) config('kimia.reservation_minutes', 20)),
                'stock_reserved_at' => now(),
            ]);

            $transaction->log('created', "Commande créée : {$quantite} × {$tarif->typeBillet?->nom_type}, {$transaction->montantFormate()}", [
                'tarif' => (float) $tarif->prix_unitaire.' '.$tarif->devise,
                'devise_client' => $data['devise'],
            ]);
            $transaction->log('stock_reserved', "{$quantite} place(s) réservée(s) jusqu'à ".$transaction->expires_at->format('H:i'));

            return $transaction;
        });
    }

    // ------------------------------------------------------------------ 2. Lancement du paiement

    /** @return array{status:int, body:array} */
    public function demarrerPaiement(string $reference): array
    {
        // Relance d'un paiement déjà envoyé : autorisée uniquement si le fournisseur confirme l'échec de la
        // tentative précédente (sinon le client pourrait être débité deux fois). Vérifié hors verrou (appel HTTP).
        $avant = Transaction::where('reference', $reference)->first();
        $relanceDepuis = null;
        if ($avant && $avant->statut === TransactionStatut::PAIEMENT_EN_COURS && $avant->payment_started_at?->lte(now()->subMinutes(2))) {
            $this->exigerEchecTentativePrecedente($avant);
            $relanceDepuis = $avant->payment_started_at;
        }

        $transaction = DB::transaction(function () use ($reference, $relanceDepuis) {
            $tx = Transaction::where('reference', $reference)->lockForUpdate()->first();

            if (! $tx) {
                throw new PurchaseException('Transaction introuvable.', 404, 'not_found');
            }
            if ($tx->isPaid()) {
                throw new PurchaseException('Cette commande est déjà payée.', 409, 'already_paid');
            }
            if (! $tx->statut->isPending() && $tx->statut !== TransactionStatut::ECHOUE) {
                throw new PurchaseException('Cette commande n\'est plus payable. Recommence ton achat.', 422, 'not_payable');
            }
            if ($tx->enControle()) {
                throw new PurchaseException('Un paiement a été reçu pour cette commande et est en cours de contrôle. Contacte le support, ne repaie pas.', 409, 'under_review');
            }
            // Paiement en cours non vérifié, ou relancé entre-temps par une requête concurrente.
            if ($tx->statut === TransactionStatut::PAIEMENT_EN_COURS
                && (! $relanceDepuis || ! $tx->payment_started_at?->equalTo($relanceDepuis))) {
                throw new PurchaseException('Un paiement est déjà en cours. Valide-le sur ton téléphone.', 409, 'active_payment');
            }
            if ($tx->expires_at?->isPast()) {
                throw new PurchaseException('Commande expirée. Recommence ton achat.', 422, 'expired');
            }
            if (! $tx->hasReservedStock()) {
                throw new PurchaseException('Les places de cette commande ont été libérées. Recommence ton achat.', 422, 'stock_released');
            }

            $tx->update(['statut' => TransactionStatut::PAIEMENT_EN_COURS, 'payment_started_at' => now(), 'failed_at' => null]);

            return $tx;
        });

        $gateway = $this->gateways->driver($transaction->gateway);
        $result = $gateway->initiate($transaction, $this->callbackUrl($gateway->name()));

        if ($result->accepted) {
            $transaction->update(['provider_reference' => $result->providerReference ?? $transaction->provider_reference]);
            $transaction->log('payment_started', 'Demande de paiement envoyée au '.$transaction->methode_paiement.' du client via '.$gateway->name(), [
                'provider_reference' => $result->providerReference,
            ]);

            return ['status' => 200, 'body' => [
                'status' => true,
                'pending' => true,
                'message' => 'Valide le paiement sur ton téléphone.',
                'transaction_reference' => $transaction->reference,
            ]];
        }

        if ($result->uncertain) {
            $transaction->log('payment_uncertain', 'Réponse fournisseur incertaine : en attente de confirmation', ['message' => $result->message]);

            return ['status' => 202, 'body' => [
                'status' => true,
                'pending' => true,
                'message' => 'Paiement en cours de traitement. Vérifie ton téléphone.',
                'transaction_reference' => $transaction->reference,
            ]];
        }

        $transaction->update(['statut' => TransactionStatut::ECHOUE, 'failed_at' => now()]);
        $transaction->log('payment_rejected', 'Paiement refusé par le fournisseur', ['message' => $result->message]);

        // La réservation est conservée jusqu'à expiration : le client peut réessayer.
        return ['status' => 502, 'body' => [
            'status' => false,
            'message' => 'Le paiement n\'a pas pu être lancé. Vérifie ton numéro et ton solde, puis réessaie.',
            'error' => $result->message,
        ]];
    }

    /**
     * Lève une exception sauf si le fournisseur confirme que la tentative en cours a échoué.
     * Payée → la commande est confirmée ; en attente ou fournisseur injoignable → pas de relance.
     */
    private function exigerEchecTentativePrecedente(Transaction $tx): void
    {
        $gateway = $this->gateways->driver($tx->gateway);
        $enCours = new PurchaseException(
            'Un paiement est déjà en cours pour cette commande. Valide-le ou refuse-le sur ton téléphone, puis réessaie dans quelques minutes.',
            409,
            'active_payment'
        );

        if (! $gateway->canVerify()) {
            throw $enCours;
        }

        $verification = $gateway->verify($tx);

        if ($verification->isSuccess()) {
            if ($this->reconcile($tx, 'relance')->isPaid()) {
                throw new PurchaseException('Cette commande est déjà payée.', 409, 'already_paid');
            }
            throw $enCours;
        }

        if (! $verification->isFailed()) {
            throw $enCours;
        }

        $tx->log('previous_attempt_failed', 'Tentative précédente confirmée en échec par le fournisseur : relance autorisée');
    }

    // ------------------------------------------------------------------ 3. Callback

    /** @return array{status:int, body:array} */
    public function handleCallback(Request $request, ?string $gatewayHint = null): array
    {
        $payload = $request->all();

        // Route historique sans passerelle dans l'URL : on cherche la référence selon chaque format connu.
        $candidates = $gatewayHint ? [$gatewayHint] : array_unique(['maishapay', 'flexpay', ...PaymentGatewayManager::available()]);
        $reference = null;
        foreach ($candidates as $name) {
            $hintGateway = $this->gateways->driver($name);
            if ($reference = $hintGateway->callbackReference($payload)) {
                break;
            }
        }

        Log::info('Callback paiement reçu', [
            'gateway' => $hintGateway->name(),
            'reference' => $reference,
            'statut_annonce' => $hintGateway->callbackStatus($payload),
            'signature' => $request->hasHeader('X-Signature') || $request->hasHeader('X-Flexpay-Signature'),
        ]);

        if (! $reference) {
            return ['status' => 422, 'body' => ['status' => false, 'message' => 'Référence transaction absente.']];
        }

        $transaction = Transaction::where('reference', $reference)->first();

        if (! $transaction) {
            return ['status' => 404, 'body' => ['status' => false, 'message' => 'Transaction introuvable.']];
        }

        $gateway = $this->gateways->driver($transaction->gateway);
        $authentic = $gateway->isAuthenticCallback($request);

        if ($authentic === false) {
            $transaction->log('callback_rejected', 'Callback rejeté : signature invalide', ['ip' => $request->ip()]);

            return ['status' => 401, 'body' => ['status' => false, 'message' => 'Signature invalide.']];
        }

        // Notification rejouée (le fournisseur réessaie) ou tardive : accusé de réception sans aucun traitement.
        if ($transaction->isPaid() || $transaction->enControle()
            || in_array($transaction->statut, [TransactionStatut::REMBOURSE, TransactionStatut::ANNULE], true)) {
            $transaction->log('callback_ignored', 'Callback ignoré : commande déjà traitée ('.$transaction->statut->label().')', [
                'statut_annonce' => $gateway->callbackStatus($payload),
            ]);

            return ['status' => 200, 'body' => ['status' => true, 'message' => 'Transaction déjà traitée.']];
        }

        $transaction->log('callback_received', 'Callback reçu ('.$gateway->callbackStatus($payload).')', [
            'signature' => $authentic === null ? 'non configurée' : 'valide',
        ]);

        $transaction->update([
            'callback_payload' => $this->sanitizePayload($payload),
            'gateway_reference' => $payload['gatewayReference'] ?? $payload['transactionId'] ?? $payload['provider_reference'] ?? $transaction->gateway_reference,
        ]);
        $this->rattacherOrderNumber($transaction, $gateway, $payload['orderNumber'] ?? null);

        $fallback = null;
        if (! $gateway->canVerify()) {
            // Sans API de vérification, seul un callback signé (ou le mode local assoupli) fait foi.
            if ($authentic === true || $this->relaxedLocal()) {
                // Montant à plat, ou order.cost / cost (format MaishaPay) : jamais le total frais compris.
                [$montant, $devise] = MaishaPayGateway::montant($payload);
                $fallback = new PaymentVerification($gateway->callbackStatus($payload), $montant, $devise);
            }
        }

        $transaction = $this->reconcile($transaction->fresh(), 'callback', $fallback);

        return match (true) {
            $transaction->isPaid() => ['status' => 200, 'body' => [
                'status' => true,
                'message' => 'Paiement confirmé.',
                'numero_commande' => $transaction->reference,
                'statut' => $transaction->statut->value,
            ]],
            $transaction->statut === TransactionStatut::ECHOUE => ['status' => 200, 'body' => ['status' => false, 'message' => 'Paiement non abouti.']],
            default => ['status' => 202, 'body' => ['status' => true, 'pending' => true, 'message' => 'Paiement en attente de confirmation fournisseur.']],
        };
    }

    /**
     * Initiation FlexPay sans réponse (délai dépassé) : seul le callback apporte l'orderNumber. Il n'est pas signé,
     * donc jamais cru sur parole, sinon un paiement déjà utilisé pourrait valider une autre commande.
     */
    private function rattacherOrderNumber(Transaction $transaction, PaymentGateway $gateway, mixed $orderNumber): void
    {
        if (! $gateway instanceof FlexPayGateway || $transaction->provider_reference
            || ! $transaction->payment_started_at || ! is_string($orderNumber) || $orderNumber === '') {
            return;
        }

        if ($gateway->orderNumberConfirme($transaction, $orderNumber)) {
            $transaction->update(['provider_reference' => $orderNumber]);
        } else {
            $transaction->log('order_number_rejected', 'orderNumber du callback ignoré : non rattaché à cette commande par FlexPay', [
                'order_number' => Str::limit($orderNumber, 100),
            ]);
        }
    }

    // ------------------------------------------------------------------ Réconciliation

    /**
     * Interroge le fournisseur et applique l'état réel. Utilisé par le callback et par la tâche planifiée
     * (paiements dont le callback n'est jamais arrivé).
     */
    public function reconcile(Transaction $transaction, string $source = 'manual', ?PaymentVerification $fallback = null): Transaction
    {
        // Un seul traitement à la fois par commande (callback, planificateur, page de confirmation, admin).
        // Le callback attend son tour : il peut porter la seule information disponible (callback signé sans API).
        $verrou = $this->verrouPaiement($transaction);
        $attente = in_array($source, ['callback', 'relance'], true) ? (int) config('kimia.payments.lock_wait', 10) : 0;

        try {
            $verrou->block($attente);
        } catch (LockTimeoutException) {
            return $transaction->fresh();
        }

        try {
            return $this->appliquerEtatFournisseur($transaction->fresh(), $source, $fallback);
        } finally {
            $verrou->release();
        }
    }

    /** Verrou distribué (store de cache partagé) propre à une commande. */
    private function verrouPaiement(Transaction $transaction): Lock
    {
        return Cache::lock('paiement:traitement:'.$transaction->id, 90);
    }

    /** À n'appeler que sous verrouPaiement(). */
    private function appliquerEtatFournisseur(Transaction $transaction, string $source, ?PaymentVerification $fallback = null): Transaction
    {
        if ($transaction->isPaid() || $transaction->statut === TransactionStatut::REMBOURSE) {
            return $transaction;
        }

        $gateway = $this->gateways->driver($transaction->gateway);
        $verification = $gateway->canVerify() ? $gateway->verify($transaction) : $fallback;

        if (! $verification || $verification->status === PaymentVerification::UNREACHABLE) {
            $transaction->log('verification_unavailable', 'Confirmation fournisseur impossible pour le moment', [
                'source' => $source,
                'message' => $verification?->message ?? 'aucune API de vérification et callback non signé',
            ]);

            return $transaction;
        }

        $transaction->log('verified', 'Statut confirmé par le fournisseur : '.$verification->status, ['source' => $source]);

        if ($verification->isFailed()) {
            return $this->marquerEchec($transaction, 'Paiement refusé ou annulé chez le fournisseur.');
        }

        if (! $verification->isSuccess()) {
            return $transaction;
        }

        // Dernier rempart : un même orderNumber FlexPay ne paie qu'une seule commande.
        if ($transaction->gateway === 'flexpay' && $transaction->provider_reference
            && Transaction::where('gateway', 'flexpay')->where('provider_reference', $transaction->provider_reference)
                ->whereKeyNot($transaction->id)->whereNotNull('paid_at')->exists()) {
            return $this->mettreEnControle($transaction, 'provider_reference_reused', 'Paiement déjà utilisé par une autre commande : contrôle manuel requis', [
                'provider_reference' => $transaction->provider_reference,
            ]);
        }

        // Un succès sans montant ni devise ne prouve rien (le callback MaishaPay n'en contient pas) :
        // pas de billet sans contrôle, sauf en local assoupli pour pouvoir tester le circuit.
        if ($verification->amount === null || $verification->currency === null) {
            if (! $this->relaxedLocal()) {
                return $this->mettreEnControle($transaction, 'amount_missing', 'Montant ou devise non confirmés par le fournisseur : contrôle manuel requis', [
                    'montant_recu' => $verification->amount,
                    'devise_recue' => $verification->currency,
                ]);
            }
            $transaction->log('amount_unverified', 'Montant non vérifié (mode local assoupli uniquement)');
        }

        if ($verification->amount !== null && abs($verification->amount - (float) $transaction->montant) > 0.01) {
            return $this->mettreEnControle($transaction, 'amount_mismatch', 'Montant payé incohérent : contrôle manuel requis', [
                'attendu' => (float) $transaction->montant,
                'recu' => $verification->amount,
            ]);
        }

        if ($verification->currency !== null && $verification->currency !== strtoupper((string) $transaction->devise)) {
            return $this->mettreEnControle($transaction, 'currency_mismatch', 'Devise payée incohérente : contrôle manuel requis', [
                'attendue' => $transaction->devise,
                'recue' => $verification->currency,
            ]);
        }

        return $this->confirmer($transaction, $verification->providerReference);
    }

    /** Paiement incohérent : bloqué pour arbitrage, une seule fois, sans jamais écraser une commande payée. */
    private function mettreEnControle(Transaction $transaction, string $type, string $message, array $data): Transaction
    {
        DB::transaction(function () use ($transaction, $type, $message, $data) {
            $tx = Transaction::lockForUpdate()->find($transaction->id);
            if (! $tx || $tx->isPaid() || $tx->enControle() || ! in_array($tx->statut, $this->statutsEnAttente(), true)) {
                return;
            }
            $tx->update(['statut' => TransactionStatut::ECHOUE, 'failed_at' => now()]);
            $tx->log($type, $message, $data);
        });

        return $transaction->fresh();
    }

    /** Statuts qu'une réponse fournisseur peut encore faire évoluer (jamais un statut final). */
    private function statutsEnAttente(): array
    {
        return [TransactionStatut::EN_ATTENTE, TransactionStatut::PAIEMENT_EN_COURS, TransactionStatut::ECHOUE];
    }

    // ------------------------------------------------------------------ 4. Confirmation & billet

    public function confirmer(Transaction $transaction, ?string $providerReference = null, ?User $by = null): Transaction
    {
        $billetCree = DB::transaction(function () use ($transaction, $providerReference, $by) {
            $tx = Transaction::lockForUpdate()->findOrFail($transaction->id);

            if ($tx->billet_id && $tx->isPaid()) {
                return false;
            }

            if (! $tx->hasReservedStock()) {
                // Paiement arrivé après libération des places : on honore l'achat et on signale la surréservation.
                $tarif = EvenementTypeBillet::where('evenement_id', $tx->evenement_id)
                    ->where('type_billet_id', $tx->type_billet_id)->lockForUpdate()->first();
                $disponible = (int) ($tarif?->nombre_billet ?? 0);
                $tarif?->update(['nombre_billet' => max(0, $disponible - (int) $tx->nombre_billet)]);
                if ($disponible < (int) $tx->nombre_billet) {
                    $tx->log('overbooking', 'Paiement tardif confirmé alors que le stock était épuisé : surréservation à arbitrer', [
                        'disponible' => $disponible,
                    ], $by);
                }
                $tx->stock_reserved_at = now();
                $tx->stock_released_at = null;
            }

            $billet = $tx->billet_id ? Billet::withTrashed()->find($tx->billet_id) : null;

            if (! $billet) {
                $billet = Billet::create([
                    'nom_auteur' => $tx->nom_complet_client,
                    'numero' => $tx->numero_telephone,
                    'email' => $tx->email_client,
                    'billetImage' => null,
                    'code_billet' => Billet::generateCode(),
                    'evenement_id' => $tx->evenement_id,
                    'type_billet_id' => $tx->type_billet_id,
                    'quantite' => $tx->nombre_billet,
                    'quantite_fictif' => $tx->nombre_billet,
                    'statut' => BilletStatut::VALIDE,
                    'date_achat' => now(),
                ]);
            }

            $tx->fill([
                'billet_id' => $billet->id,
                'statut' => TransactionStatut::PAYE_SANS_BILLET,
                'paid_at' => $tx->paid_at ?? now(),
                'failed_at' => null,
                'gateway_reference' => $providerReference ?? $tx->gateway_reference,
            ])->save();

            $tx->log('paid', 'Paiement confirmé — billet '.$billet->code_billet.' émis', [], $by);

            return true;
        });

        $transaction = $transaction->fresh(['billet']);

        if ($billetCree || ! $transaction->billet?->billetImage) {
            $this->genererPdf($transaction);
        }

        if ($billetCree) {
            $this->envoyerBillet($transaction, automatique: true);
            $this->notifierAchat($transaction);
        }

        return $transaction->fresh(['billet']);
    }

    /**
     * Confirmation d'achat par SMS (module de notifications) : l'email est déjà couvert par l'envoi du billet PDF.
     */
    private function notifierAchat(Transaction $transaction): void
    {
        try {
            app(NotificationDispatchService::class)->createCampaign([
                'name' => 'Confirmation d’achat de billet',
                'subject' => 'Confirmation de votre achat - '.($transaction->evenement?->nom ?? 'événement'),
                'message' => sprintf(
                    'Kimia Ticket : paiement confirmé pour « %s ». %s billet(s), code %s. Ton billet : %s',
                    $transaction->evenement?->nom ?? 'événement',
                    $transaction->nombre_billet,
                    $transaction->billet?->code_billet,
                    \Illuminate\Support\Facades\URL::signedRoute('billets.public', ['code' => $transaction->billet?->code_billet])
                ),
                'channels' => ['sms'],
                'trigger' => 'purchase',
                'event_id' => $transaction->evenement_id,
                'source_key' => 'purchase-'.$transaction->reference,
            ], [[
                'name' => $transaction->nom_complet_client,
                'email' => $transaction->email_client,
                'phone' => $transaction->numero_telephone,
            ]]);
        } catch (Throwable $e) {
            Log::error('Échec de la notification de confirmation d’achat', ['transaction_id' => $transaction->id, 'error' => $e->getMessage()]);
        }
    }

    public function genererPdf(Transaction $transaction): bool
    {
        try {
            $this->pdf->generateForTransaction($transaction);
            // Mise à jour conditionnelle : un remboursement concurrent n'est jamais écrasé.
            Transaction::whereKey($transaction->id)->where('statut', TransactionStatut::PAYE_SANS_BILLET->value)
                ->update(['statut' => TransactionStatut::PAYE->value]);
            $transaction->log('ticket_generated', 'Billet PDF généré');

            return true;
        } catch (Throwable $e) {
            Transaction::whereKey($transaction->id)->where('statut', TransactionStatut::PAYE->value)
                ->update(['statut' => TransactionStatut::PAYE_SANS_BILLET->value]);
            $transaction->log('ticket_generation_failed', 'Échec de génération du PDF : nouvelle tentative programmée', ['error' => Str::limit($e->getMessage(), 200)]);
            Log::error('Génération billet en échec', ['reference' => $transaction->reference, 'error' => $e->getMessage()]);
            RegenerateTicketPdfJob::dispatch($transaction->id)->delay(now()->addMinute());

            return false;
        }
    }

    /**
     * @param  bool  $automatique  envoi déclenché par la confirmation du paiement : jamais deux fois.
     *                             Les renvois demandés par le client ou l'admin passent avec false.
     */
    public function envoyerBillet(Transaction $transaction, ?string $email = null, bool $automatique = false): bool
    {
        if ($email) {
            $transaction->update(['email_client' => $email]);
            $transaction->billet?->update(['email' => $email]);
        }

        if (! $transaction->fresh()->email_client) {
            return false;
        }

        SendTicketEmailJob::dispatch($transaction->id, $automatique);

        return true;
    }

    // ------------------------------------------------------------------ Échec, expiration, stock

    public function marquerEchec(Transaction $transaction, string $raison): Transaction
    {
        DB::transaction(function () use ($transaction, $raison) {
            $tx = Transaction::lockForUpdate()->find($transaction->id);
            // Notification tardive ou rejouée : un statut final (payé, expiré, annulé, remboursé) ne régresse jamais.
            if (! $tx || $tx->isPaid() || $tx->enControle() || ! in_array($tx->statut, $this->statutsEnAttente(), true)) {
                return;
            }
            if ($tx->statut !== TransactionStatut::ECHOUE || $tx->hasReservedStock()) {
                $tx->update(['statut' => TransactionStatut::ECHOUE, 'failed_at' => $tx->failed_at ?? now()]);
                $tx->log('failed', $raison);
            }
            $this->libererStock($tx, 'échec du paiement');
        });

        return $transaction->fresh();
    }

    public function libererStock(Transaction $tx, string $raison): void
    {
        if (! $tx->hasReservedStock() || $tx->isPaid()) {
            return;
        }

        EvenementTypeBillet::where('evenement_id', $tx->evenement_id)
            ->where('type_billet_id', $tx->type_billet_id)
            ->lockForUpdate()
            ->first()
            ?->increment('nombre_billet', (int) $tx->nombre_billet);

        $tx->update(['stock_released_at' => now()]);
        $tx->log('stock_released', "{$tx->nombre_billet} place(s) remise(s) en vente ({$raison})");
    }

    /** Commandes non payées dont la réservation est dépassée. */
    public function expirerCommandes(int $graceMinutes = 10): int
    {
        $count = 0;

        Transaction::whereIn('statut', [TransactionStatut::EN_ATTENTE->value, TransactionStatut::PAIEMENT_EN_COURS->value, TransactionStatut::ECHOUE->value])
            ->whereNull('stock_released_at')
            ->whereNotNull('stock_reserved_at')
            ->where('expires_at', '<', now()->subMinutes($graceMinutes))
            ->orderBy('id')
            ->each(function (Transaction $tx) use (&$count) {
                // Même verrou que le callback : on n'expire pas une commande en cours de confirmation.
                $verrou = $this->verrouPaiement($tx);
                if (! $verrou->get()) {
                    return; // traitée au prochain passage
                }

                try {
                    $tx = $tx->fresh();
                    if ($tx->statut === TransactionStatut::PAIEMENT_EN_COURS) {
                        $tx = $this->appliquerEtatFournisseur($tx, 'expiration');
                    }

                    $expiree = DB::transaction(function () use ($tx) {
                        $locked = Transaction::lockForUpdate()->find($tx->id);
                        if ($locked->isPaid() || $locked->enControle() || ! $locked->hasReservedStock()) {
                            return false;
                        }
                        if ($locked->statut !== TransactionStatut::ECHOUE) {
                            $locked->update(['statut' => TransactionStatut::EXPIRE]);
                            $locked->log('expired', 'Commande expirée sans paiement confirmé');
                        }
                        $this->libererStock($locked, 'réservation expirée');

                        return true;
                    });
                } finally {
                    $verrou->release();
                }

                $count += $expiree ? 1 : 0;
            });

        return $count;
    }

    // ------------------------------------------------------------------ Outils

    public function callbackUrl(string $gateway): string
    {
        $path = route('transactions.callback.gateway', ['gateway' => $gateway], false);
        $base = rtrim((string) config('kimia.payments.callback_base_url'), '/');

        return $base !== '' ? $base.$path : url($path);
    }

    private function relaxedLocal(): bool
    {
        return app()->environment('local') && (bool) config('kimia.payments.relaxed_local_callback');
    }

    private function generateReference(): string
    {
        do {
            $ref = 'CMD-'.now()->format('ymd').'-'.strtoupper(Str::random(10));
        } while (Transaction::where('reference', $ref)->exists());

        return $ref;
    }

    /** On ne conserve pas les données personnelles ni les secrets du payload brut. */
    private function sanitizePayload(array $payload): array
    {
        $keep = ['transactionReference', 'reference', 'transactionStatus', 'status', 'code', 'message',
            'amount', 'currency', 'orderNumber', 'provider_reference', 'providerReference', 'gatewayReference',
            'transactionId', 'channel', 'createdAt'];

        return array_intersect_key($payload, array_flip($keep));
    }
}
