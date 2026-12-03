<?php

namespace App\Enums;

enum TransactionStatut: string
{
    case EN_ATTENTE = 'en_attente';
    case PAIEMENT_EN_COURS = 'paiement_en_cours';
    case PAYE = 'paye';
    case PAYE_SANS_BILLET = 'paye_sans_billet';
    case ECHOUE = 'echoue';
    case EXPIRE = 'expire';
    case ANNULE = 'annule';
    case REMBOURSE = 'rembourse';

    public function label(): string
    {
        return match ($this) {
            self::EN_ATTENTE => 'En attente',
            self::PAIEMENT_EN_COURS => 'Paiement en cours',
            self::PAYE => 'Payé',
            self::PAYE_SANS_BILLET => 'Payé — billet à générer',
            self::ECHOUE => 'Échoué',
            self::EXPIRE => 'Expiré',
            self::ANNULE => 'Annulé',
            self::REMBOURSE => 'Remboursé',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::PAYE => 'success',
            self::PAYE_SANS_BILLET, self::PAIEMENT_EN_COURS => 'warning',
            self::EN_ATTENTE => 'neutral',
            self::ECHOUE, self::ANNULE => 'danger',
            self::EXPIRE => 'muted',
            self::REMBOURSE => 'info',
        };
    }

    public function isPaid(): bool
    {
        return in_array($this, self::paid(), true);
    }

    public function isPending(): bool
    {
        return in_array($this, [self::EN_ATTENTE, self::PAIEMENT_EN_COURS], true);
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::PAYE, self::ECHOUE, self::EXPIRE, self::ANNULE, self::REMBOURSE], true);
    }

    /** @return array<int, self> */
    public static function paid(): array
    {
        return [self::PAYE, self::PAYE_SANS_BILLET];
    }

    /** @return array<int, string> */
    public static function paidValues(): array
    {
        return array_map(fn (self $s) => $s->value, self::paid());
    }

    public static function fromLegacy(?string $value): self
    {
        return match (strtolower(trim((string) $value))) {
            'paye', 'completee', 'complete', 'success' => self::PAYE,
            'paye_sans_billet' => self::PAYE_SANS_BILLET,
            'paiement_en_cours' => self::PAIEMENT_EN_COURS,
            'echoue', 'echouee', 'failed' => self::ECHOUE,
            'expire' => self::EXPIRE,
            'annulee', 'annule' => self::ANNULE,
            'rembourse' => self::REMBOURSE,
            default => self::EN_ATTENTE,
        };
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
