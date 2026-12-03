<?php

namespace App\Models;

use App\Enums\Devise;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tarif d'une catégorie de billet pour un événement.
 * `nombre_billet` = stock restant (réservations déduites), `quantite_initiale` = stock mis en vente.
 */
class EvenementTypeBillet extends Model
{
    use HasFactory;

    protected $fillable = [
        'evenement_id',
        'type_billet_id',
        'nombre_billet',
        'quantite_initiale',
        'prix_unitaire',
        'devise',
    ];

    protected function casts(): array
    {
        return ['nombre_billet' => 'integer', 'quantite_initiale' => 'integer'];
    }

    public function typeBillet(): BelongsTo
    {
        return $this->belongsTo(TypeBillet::class, 'type_billet_id');
    }

    public function evenement(): BelongsTo
    {
        return $this->belongsTo(Evenement::class, 'evenement_id')->withTrashed();
    }

    public function vendus(): int
    {
        return max(0, (int) ($this->quantite_initiale ?? $this->nombre_billet) - (int) $this->nombre_billet);
    }

    public function prixFormate(): string
    {
        return (Devise::tryFrom((string) $this->devise) ?? Devise::CDF)->format($this->prix_unitaire);
    }
}
