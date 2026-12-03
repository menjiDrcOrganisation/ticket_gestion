<?php

namespace App\Services\Payments;

use InvalidArgumentException;
use RuntimeException;

class PaymentGatewayManager
{
    /** @var array<string, PaymentGateway> */
    private array $resolved = [];

    public function default(): PaymentGateway
    {
        return $this->driver((string) config('kimia.payments.default', 'maishapay'));
    }

    public function driver(?string $name): PaymentGateway
    {
        $name = strtolower((string) ($name ?: config('kimia.payments.default')));

        return $this->resolved[$name] ??= match ($name) {
            'maishapay' => new MaishaPayGateway((array) config('kimia.payments.maishapay')),
            'flexpay' => new FlexPayGateway((array) config('kimia.payments.flexpay')),
            'fake' => $this->fake(),
            default => throw new InvalidArgumentException("Passerelle de paiement inconnue : {$name}"),
        };
    }

    /** @return array<int, string> */
    public static function available(): array
    {
        return self::fakeAllowed() ? ['maishapay', 'flexpay', 'fake'] : ['maishapay', 'flexpay'];
    }

    /** Paiement simulé : uniquement en local et dans les tests automatisés (jamais en staging ni en production). */
    public static function fakeAllowed(): bool
    {
        return app()->environment(['local', 'testing']);
    }

    private function fake(): FakeGateway
    {
        if (! self::fakeAllowed()) {
            throw new RuntimeException('La passerelle simulée est réservée au développement local.');
        }

        return new FakeGateway;
    }
}
