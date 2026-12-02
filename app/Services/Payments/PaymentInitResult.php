<?php

namespace App\Services\Payments;

final class PaymentInitResult
{
    public function __construct(
        public readonly bool $accepted,
        public readonly bool $uncertain = false,
        public readonly ?string $providerReference = null,
        public readonly ?string $message = null,
        public readonly array $raw = [],
    ) {}

    public static function accepted(?string $providerReference, array $raw = []): self
    {
        return new self(true, false, $providerReference, null, $raw);
    }

    public static function rejected(string $message, array $raw = []): self
    {
        return new self(false, false, null, $message, $raw);
    }

    /** Timeout / erreur réseau : le paiement a peut-être été déclenché. */
    public static function uncertain(string $message, array $raw = []): self
    {
        return new self(false, true, null, $message, $raw);
    }
}
