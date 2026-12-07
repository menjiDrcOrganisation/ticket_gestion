<?php

namespace App\Services\Payments;

use App\Models\Transaction;
use Illuminate\Http\Request;

/**
 * Passerelle simulée pour le développement local et les tests automatisés.
 * Refusée hors environnements local/testing par PaymentGatewayManager.
 * Un numéro se terminant par 0000 simule un refus.
 */
class FakeGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'fake';
    }

    public function initiate(Transaction $transaction, string $callbackUrl): PaymentInitResult
    {
        if (str_ends_with((string) $transaction->numero_telephone, '0000')) {
            return PaymentInitResult::rejected('Solde insuffisant (simulation).');
        }

        return PaymentInitResult::accepted('FAKE-'.$transaction->reference);
    }

    public function canVerify(): bool
    {
        return true;
    }

    public function verify(Transaction $transaction): PaymentVerification
    {
        if (str_ends_with((string) $transaction->numero_telephone, '0000')) {
            return new PaymentVerification(PaymentVerification::FAILED);
        }

        return new PaymentVerification(
            PaymentVerification::SUCCESS,
            (float) $transaction->montant,
            $transaction->devise,
            'FAKE-'.$transaction->reference,
        );
    }

    public function callbackReference(array $payload): ?string
    {
        return isset($payload['reference']) ? (string) $payload['reference'] : null;
    }

    public function callbackStatus(array $payload): string
    {
        return ($payload['status'] ?? '') === 'SUCCESS' ? PaymentVerification::SUCCESS : PaymentVerification::FAILED;
    }

    public function isAuthenticCallback(Request $request): ?bool
    {
        return null;
    }

    public function missingConfiguration(): array
    {
        return [];
    }
}
