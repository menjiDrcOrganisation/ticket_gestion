<?php

namespace App\Services\Payments;

use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Intégration FlexPay (issue #41) — collecte Mobile Money (M-Pesa, Orange Money, Airtel Money, Afrimoney).
 *
 * - POST {payment_url}  { merchant, type: "1", phone, reference, amount, currency, callbackUrl }
 *   → { code: "0", message, orderNumber }   (code 0 = demande acceptée, pas encore payée)
 * - GET  {check_url}/{orderNumber}
 *   → { code: "0", transaction: { status: "0" (succès) | "1" (échec) | autre (en attente), amount, currency } }
 * - Callback : { code: "0", reference, orderNumber, provider_reference, amount, currency, … }
 *
 * Le callback n'est jamais suffisant : le paiement est toujours confirmé via /check.
 * Les URL sont paramétrables (FLEXPAY_PAYMENT_URL / FLEXPAY_CHECK_URL) : à valider avec la
 * documentation contractuelle FlexPay fournie au marchand.
 */
class FlexPayGateway implements PaymentGateway
{
    use VerifiesHmac;

    public function __construct(private readonly array $config) {}

    public function name(): string
    {
        return 'flexpay';
    }

    public function initiate(Transaction $transaction, string $callbackUrl): PaymentInitResult
    {
        if (empty($this->config['merchant']) || empty($this->config['token'])) {
            return PaymentInitResult::rejected('Passerelle FlexPay non configurée (FLEXPAY_MERCHANT / FLEXPAY_TOKEN).');
        }

        try {
            $response = Http::timeout($this->config['timeout'] ?? 30)
                ->withToken($this->config['token'])
                ->acceptJson()
                ->post($this->config['payment_url'], [
                    'merchant' => $this->config['merchant'],
                    'type' => '1',
                    'phone' => self::normalizePhone($transaction->numero_telephone),
                    'reference' => $transaction->reference,
                    'amount' => (string) round((float) $transaction->montant, 2),
                    'currency' => $transaction->devise,
                    'callbackUrl' => $callbackUrl,
                ]);

            $data = (array) $response->json();
            $code = (string) ($data['code'] ?? '');

            if ($response->successful() && $code === '0') {
                return PaymentInitResult::accepted($data['orderNumber'] ?? null, $data);
            }

            $message = (string) ($data['message'] ?? 'Demande refusée par FlexPay.');

            if ($response->serverError() || $response->status() === 429) {
                return PaymentInitResult::uncertain($message, $data);
            }

            return PaymentInitResult::rejected($message, $data);
        } catch (Throwable $e) {
            Log::warning('FlexPay initiation incertaine', ['reference' => $transaction->reference, 'error' => $e->getMessage()]);

            return PaymentInitResult::uncertain('Délai dépassé chez FlexPay.');
        }
    }

    public function canVerify(): bool
    {
        return ! empty($this->config['token']) && ! empty($this->config['check_url']);
    }

    public function verify(Transaction $transaction): PaymentVerification
    {
        $orderNumber = $transaction->provider_reference;

        if (! $orderNumber) {
            return new PaymentVerification(PaymentVerification::UNREACHABLE, message: 'orderNumber FlexPay inconnu.');
        }

        try {
            $response = Http::timeout($this->config['timeout'] ?? 30)
                ->retry(3, 500, throw: false)
                ->withToken($this->config['token'])
                ->acceptJson()
                ->get(rtrim($this->config['check_url'], '/').'/'.urlencode($orderNumber));

            if (! $response->successful()) {
                return new PaymentVerification(PaymentVerification::UNREACHABLE, message: 'HTTP '.$response->status());
            }

            $data = (array) $response->json();
            $tx = (array) ($data['transaction'] ?? []);

            if ((string) ($data['code'] ?? '') !== '0' || $tx === []) {
                return new PaymentVerification(PaymentVerification::PENDING, raw: $data, message: (string) ($data['message'] ?? ''));
            }

            // Ne jamais confirmer une commande avec le paiement d'une autre.
            $refRenvoyee = $tx['reference'] ?? $data['reference'] ?? null;
            if ($refRenvoyee !== null && (string) $refRenvoyee !== $transaction->reference) {
                return new PaymentVerification(PaymentVerification::UNREACHABLE, message: 'Référence fournisseur différente : '.$refRenvoyee, raw: $data);
            }

            $status = (string) ($tx['status'] ?? '');

            return new PaymentVerification(
                match ($status) {
                    '0' => PaymentVerification::SUCCESS,
                    '1' => PaymentVerification::FAILED,
                    default => PaymentVerification::PENDING,
                },
                isset($tx['amount']) ? (float) $tx['amount'] : null,
                isset($tx['currency']) ? strtoupper((string) $tx['currency']) : null,
                $tx['provider_reference'] ?? $tx['providerReference'] ?? null,
                $data,
            );
        } catch (Throwable $e) {
            return new PaymentVerification(PaymentVerification::UNREACHABLE, message: $e->getMessage());
        }
    }

    /**
     * Un orderNumber reçu par callback (non signé) n'est retenu que si FlexPay le rattache lui-même à cette
     * commande. Sans référence dans la réponse de /check, rien ne prouve ce lien : il est refusé.
     */
    public function orderNumberConfirme(Transaction $transaction, string $orderNumber): bool
    {
        $essai = (clone $transaction)->forceFill(['provider_reference' => $orderNumber]);
        $raw = $this->verify($essai)->raw;
        $reference = $raw['transaction']['reference'] ?? $raw['reference'] ?? null;

        return $reference !== null && (string) $reference === $transaction->reference;
    }

    public function callbackReference(array $payload): ?string
    {
        $ref = $payload['reference'] ?? $payload['transaction']['reference'] ?? null;

        return $ref ? (string) $ref : null;
    }

    public function callbackStatus(array $payload): string
    {
        $code = (string) ($payload['code'] ?? $payload['transaction']['status'] ?? '');

        return match ($code) {
            '0' => PaymentVerification::SUCCESS,
            '1' => PaymentVerification::FAILED,
            default => PaymentVerification::PENDING,
        };
    }

    public function isAuthenticCallback(Request $request): ?bool
    {
        return $this->hmacIsValid($request, $this->config['callback_secret'] ?? null);
    }

    public function missingConfiguration(): array
    {
        return array_filter([
            'FLEXPAY_MERCHANT' => empty($this->config['merchant']) ? 'Code marchand FlexPay' : null,
            'FLEXPAY_TOKEN' => empty($this->config['token']) ? "Token d'autorisation FlexPay" : null,
            'FLEXPAY_PAYMENT_URL' => empty($this->config['payment_url']) ? 'URL du service de paiement' : null,
            'verification' => empty($this->config['check_url']) ? 'URL de vérification (FLEXPAY_CHECK_URL)' : null,
        ]);
    }

    /** FlexPay attend 243XXXXXXXXX (12 chiffres). */
    public static function normalizePhone(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            $digits = '243'.substr($digits, 1);
        }
        if (strlen($digits) === 9) {
            $digits = '243'.$digits;
        }

        return $digits;
    }
}
