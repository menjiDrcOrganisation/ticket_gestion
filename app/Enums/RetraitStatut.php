<?php

namespace App\Enums;

enum RetraitStatut: string
{
    case EN_ATTENTE = 'en_attente';
    case APPROUVE = 'approuve';
    case REFUSE = 'refuse';

    public function label(): string
    {
        return match ($this) {
            self::EN_ATTENTE => 'En attente',
            self::APPROUVE => 'Approuvé',
            self::REFUSE => 'Refusé',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::EN_ATTENTE => 'warning',
            self::APPROUVE => 'success',
            self::REFUSE => 'danger',
        };
    }

    public static function fromLegacy(?string $value): self
    {
        return match (strtolower(trim((string) $value))) {
            'approuve', 'approuvé', 'approved', 'valide' => self::APPROUVE,
            'refuse', 'refusé', 'rejected' => self::REFUSE,
            default => self::EN_ATTENTE,
        };
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
