<?php

namespace App\Services\Payments;

final class PaymentVerification
{
    public const SUCCESS = 'success';

    public const FAILED = 'failed';

    public const PENDING = 'pending';

    public const UNREACHABLE = 'unreachable';

    public function __construct(
        public readonly string $status,
        public readonly ?float $amount = null,
        public readonly ?string $currency = null,
        public readonly ?string $providerReference = null,
        public readonly array $raw = [],
        public readonly ?string $message = null,
    ) {}

    public function isSuccess(): bool
    {
        return $this->status === self::SUCCESS;
    }

    public function isFailed(): bool
    {
        return $this->status === self::FAILED;
    }

    public function isConclusive(): bool
    {
        return in_array($this->status, [self::SUCCESS, self::FAILED], true);
    }
}
