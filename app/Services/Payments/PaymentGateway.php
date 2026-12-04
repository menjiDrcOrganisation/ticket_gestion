<?php

namespace App\Services\Payments;

use App\Models\Transaction;
use Illuminate\Http\Request;

/**
 * Contrat commun à toutes les passerelles Mobile Money.
 * Toute nouvelle passerelle (FlexPay, MaishaPay, …) suit le même processus :
 * initiation → confirmation fournisseur → callback authentifié → billet.
 */
interface PaymentGateway
{
    public function name(): string;

    /** Envoie la demande de paiement (push USSD) au téléphone du client. */
    public function initiate(Transaction $transaction, string $callbackUrl): PaymentInitResult;

    /** Interroge le fournisseur pour connaître l'état réel du paiement. */
    public function verify(Transaction $transaction): PaymentVerification;

    /** La passerelle sait-elle confirmer un paiement côté serveur ? */
    public function canVerify(): bool;

    /** Référence Kimia (CMD-…) contenue dans le callback. */
    public function callbackReference(array $payload): ?string;

    /** Statut annoncé par le callback : success | failed | pending. */
    public function callbackStatus(array $payload): string;

    /**
     * Authenticité du callback. null = aucun secret configuré (le callback n'est alors qu'un déclencheur
     * et le paiement DOIT être confirmé auprès du fournisseur).
     */
    public function isAuthenticCallback(Request $request): ?bool;

    /**
     * Réglages manquants pour encaisser réellement, [clé => libellé à afficher]. Vide = prête.
     * La clé « verification » désigne l'absence de tout moyen de confirmer un paiement.
     *
     * @return array<string, string>
     */
    public function missingConfiguration(): array;
}
