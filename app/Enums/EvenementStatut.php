<?php

namespace App\Enums;

/**
 * Cycle de vie d'un événement.
 *
 * brouillon → ouvert ⇄ suspendu → fermé → archivé
 *
 * - La vente n'est possible que lorsque l'événement est « ouvert ».
 * - Le scan reste possible tant que l'événement n'est ni en brouillon ni archivé :
 *   un billet déjà vendu reste valable même si la vente est suspendue ou fermée.
 */
enum EvenementStatut: string
{
    case BROUILLON = 'brouillon';
    case OUVERT = 'ouvert';
    case SUSPENDU = 'suspendu';
    case FERME = 'ferme';
    case ARCHIVE = 'archive';

    public function label(): string
    {
        return match ($this) {
            self::BROUILLON => 'Brouillon',
            self::OUVERT => 'Ouvert',
            self::SUSPENDU => 'Suspendu',
            self::FERME => 'Fermé',
            self::ARCHIVE => 'Archivé',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::BROUILLON => 'Événement non publié',
            self::OUVERT => 'Billetterie accessible',
            self::SUSPENDU => 'Vente temporairement interrompue',
            self::FERME => 'Vente définitivement terminée',
            self::ARCHIVE => 'Événement conservé dans l\'historique',
        };
    }

    /** Couleur de badge (jeton d'interface). */
    public function tone(): string
    {
        return match ($this) {
            self::BROUILLON => 'neutral',
            self::OUVERT => 'success',
            self::SUSPENDU => 'warning',
            self::FERME => 'dark',
            self::ARCHIVE => 'muted',
        };
    }

    public function canSell(): bool
    {
        return $this === self::OUVERT;
    }

    public function canScan(): bool
    {
        return in_array($this, [self::OUVERT, self::SUSPENDU, self::FERME], true);
    }

    /** Visible dans l'API publique. */
    public function isPublic(): bool
    {
        return in_array($this, [self::OUVERT, self::SUSPENDU, self::FERME], true);
    }

    /** @return array<int, self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::BROUILLON => [self::OUVERT, self::ARCHIVE],
            self::OUVERT => [self::SUSPENDU, self::FERME],
            self::SUSPENDU => [self::OUVERT, self::FERME],
            self::FERME => [self::ARCHIVE],
            self::ARCHIVE => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    /** Transitions qu'un organisateur peut effectuer lui-même sur ses événements. */
    public function organiserTransitions(): array
    {
        return match ($this) {
            self::OUVERT => [self::SUSPENDU],
            self::SUSPENDU => [self::OUVERT],
            default => [],
        };
    }

    public function actionLabel(): string
    {
        return match ($this) {
            self::BROUILLON => 'Repasser en brouillon',
            self::OUVERT => 'Ouvrir la vente',
            self::SUSPENDU => 'Suspendre la vente',
            self::FERME => 'Fermer définitivement',
            self::ARCHIVE => 'Archiver',
        };
    }

    public static function fromLegacy(?string $value): self
    {
        return match (strtolower(trim((string) $value))) {
            'ouvert', 'encours', 'en_cours', 'actif', 'active' => self::OUVERT,
            'suspendu', 'inactif', 'inactive' => self::SUSPENDU,
            'ferme', 'fermé', 'closed' => self::FERME,
            'archive', 'archivé' => self::ARCHIVE,
            default => self::BROUILLON,
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
