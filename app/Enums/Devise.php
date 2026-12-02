<?php

namespace App\Enums;

enum Devise: string
{
    case CDF = 'CDF';
    case USD = 'USD';

    /** Format charte : devise après le montant (15 000 FC, 10 $). */
    public function format(float|int|string|null $amount, int $decimals = 0): string
    {
        $amount = (float) $amount;
        $decimals = $this === self::USD && floor($amount) != $amount ? 2 : $decimals;
        $n = number_format($amount, $decimals, ',', ' ');

        return match ($this) {
            self::CDF => $n.' FC',
            self::USD => $n.' $',
        };
    }

    public static function values(): array
    {
        return array_map(fn (self $d) => $d->value, self::cases());
    }
}
