<?php

namespace App\Enums;

enum BilletStatut: string
{
    case VALIDE = 'valide';
    case UTILISE = 'utilisee';
    case ANNULE = 'annule';

    public function label(): string
    {
        return match ($this) {
            self::VALIDE => 'Valide',
            self::UTILISE => 'Utilisé',
            self::ANNULE => 'Annulé',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::VALIDE => 'success',
            self::UTILISE => 'warning',
            self::ANNULE => 'danger',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
