<?php

namespace App\Services\Payments;

use Illuminate\Http\Request;

trait VerifiesHmac
{
    /** HMAC-SHA256 du corps brut, en-tête X-Signature (ou X-Flexpay-Signature). */
    protected function hmacIsValid(Request $request, ?string $secret): ?bool
    {
        if (empty($secret)) {
            return null;
        }

        $signature = (string) ($request->header('X-Signature')
            ?? $request->header('X-Flexpay-Signature')
            ?? '');

        if ($signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $request->getContent(), $secret);

        return hash_equals($expected, strtolower($signature));
    }

    protected static function successWord(mixed $status): bool
    {
        // trim : MaishaPay renvoie parfois « PENDING  » avec des espaces.
        return in_array(strtoupper(trim((string) $status)), ['SUCCESS', 'SUCCESSFUL', 'PAID', 'COMPLETED', 'APPROVED'], true);
    }

    protected static function failedWord(mixed $status): bool
    {
        return in_array(strtoupper(trim((string) $status)), ['FAILED', 'FAILURE', 'CANCELLED', 'CANCELED', 'REJECTED', 'DECLINED', 'EXPIRED', 'ERROR'], true);
    }
}
