<?php

namespace App\Services\Payments;

use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class MaishaPayGateway implements PaymentGateway
{
    use VerifiesHmac;

    public function __construct(private readonly array $config) {}

    public function name(): string
    {
        return 'maishapay';
    }

    public function initiate(Transaction $transaction, string $callbackUrl): PaymentInitResult
    {
        if (empty($this->config['url'])) {
            return PaymentInitResult::rejected('Passerelle MaishaPay non configurée (MOBILE_MONEY_URL).');
        }

        $payload = [
            'transactionReference' => $transaction->reference,
            'gatewayMode' => (string) $this->config['mode'],
            'publicApiKey' => $this->config['public_key'],
            'secretApiKey' => $this->config['secret_key'],
            'order' => [
                'amount' => (float) $transaction->montant,
                'currency' => $transaction->devise,
                'customerFullName' => $transaction->nom_complet_client,
                'customerEmailAdress' => $transaction->email_client ?: 'client@kimiaticket.com',
            ],
            'paymentChannel' => [
                'channel' => 'MOBILEMONEY',
                'provider' => $transaction->methode_paiement,
                'walletID' => $transaction->numero_telephone,
                'callbackUrl' => $callbackUrl,
            ],
        ];

        try {
            // MaishaPay peut ne répondre qu'après validation sur le téléphone : une coupure reste « incertaine », jamais un échec,
            // et le callback confirme. Rester sous le délai du proxy du site public (30 s).
            $response = Http::timeout((int) ($this->config['timeout'] ?? 15))->acceptJson()->post($this->config['url'], $payload);
            $data = (array) $response->json();

            if ($response->successful()) {
                return PaymentInitResult::accepted(
                    $data['transactionId'] ?? $data['reference'] ?? $data['transactionReference'] ?? null,
                    $this->safe($data)
                );
            }

            $code = $response->status();
            $message = $data['errors']['message'] ?? $data['title'] ?? $data['message'] ?? 'Erreur fournisseur.';
            $message = is_array($message) ? json_encode($message) : (string) $message;

            // 4xx (hors 408/429) = refus définitif ; le reste est incertain
            if ($code >= 400 && $code < 500 && ! in_array($code, [408, 429], true)) {
                return PaymentInitResult::rejected($message, $this->safe($data));
            }

            return PaymentInitResult::uncertain($message, $this->safe($data));
        } catch (Throwable $e) {
            Log::warning('MaishaPay initiation incertaine', ['reference' => $transaction->reference, 'error' => $e->getMessage()]);

            return PaymentInitResult::uncertain('Délai dépassé chez le fournisseur.');
        }
    }

    public function canVerify(): bool
    {
        return ! empty($this->config['verify_url']);
    }

    public function verify(Transaction $transaction): PaymentVerification
    {
        if (! $this->canVerify()) {
            return new PaymentVerification(PaymentVerification::UNREACHABLE, message: 'MOBILE_MONEY_VERIFY_URL non configurée.');
        }

        try {
            $response = Http::timeout(20)->retry(2, 1000, throw: false)->acceptJson()->post($this->config['verify_url'], [
                'transactionReference' => $transaction->reference,
                'publicApiKey' => $this->config['public_key'],
                'secretApiKey' => $this->config['secret_key'],
            ]);

            if (! $response->successful()) {
                return new PaymentVerification(PaymentVerification::UNREACHABLE, message: 'HTTP '.$response->status());
            }

            $data = (array) $response->json();
            $status = $data['transactionStatus'] ?? $data['status'] ?? null;
            $amount = $data['amount'] ?? $data['order']['amount'] ?? null;
            $currency = $data['currency'] ?? $data['order']['currency'] ?? null;

            return new PaymentVerification(
                self::successWord($status) ? PaymentVerification::SUCCESS
                    : (self::failedWord($status) ? PaymentVerification::FAILED : PaymentVerification::PENDING),
                $amount !== null ? (float) $amount : null,
                $currency ? strtoupper((string) $currency) : null,
                $data['transactionId'] ?? null,
                $this->safe($data),
            );
        } catch (Throwable $e) {
            return new PaymentVerification(PaymentVerification::UNREACHABLE, message: $e->getMessage());
        }
    }

    public function callbackReference(array $payload): ?string
    {
        $ref = $payload['transactionReference'] ?? $payload['reference'] ?? $payload['transaction_ref']
            ?? $payload['originatingTransactionId'] ?? null;

        return $ref ? (string) $ref : null;
    }

    public function callbackStatus(array $payload): string
    {
        $status = $payload['transactionStatus'] ?? $payload['status'] ?? null;

        return self::successWord($status) ? PaymentVerification::SUCCESS
            : (self::failedWord($status) ? PaymentVerification::FAILED : PaymentVerification::PENDING);
    }

    public function isAuthenticCallback(Request $request): ?bool
    {
        return $this->hmacIsValid($request, $this->config['callback_secret'] ?? null);
    }

    public function missingConfiguration(): array
    {
        $suffixe = (string) ($this->config['mode'] ?? '1') === '0' ? 'TEST' : 'PROD';

        return array_filter([
            'MOBILE_MONEY_URL' => empty($this->config['url']) ? "URL d'initiation MaishaPay" : null,
            "MAISHAPAY_PUBLIC_KEY_{$suffixe}" => empty($this->config['public_key']) ? 'Clé publique MaishaPay' : null,
            "MAISHAPAY_SECRET_KEY_{$suffixe}" => empty($this->config['secret_key']) ? 'Clé secrète MaishaPay' : null,
            'verification' => empty($this->config['verify_url']) && empty($this->config['callback_secret'])
                ? 'URL de vérification (MOBILE_MONEY_VERIFY_URL) ou secret de callback (MOBILE_MONEY_CALLBACK_SECRET)'
                : null,
        ]);
    }

    /** Jamais de clés API dans les journaux. */
    private function safe(array $data): array
    {
        unset($data['publicApiKey'], $data['secretApiKey']);

        return $data;
    }
}
