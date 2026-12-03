<?php

namespace App\Models;

use App\Enums\Devise;
use App\Enums\RetraitStatut;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Retrait extends Model
{
    use HasFactory;

    protected $fillable = [
        'organisateur_id',
        'montant',
        'devise',
        'nom_detenteur',
        'date',
        'statut',
        'motif',
        'motif_refus',
        'reference_paiement',
        'traite_par',
        'traite_le',
    ];

    protected function casts(): array
    {
        return [
            'statut' => RetraitStatut::class,
            'montant' => 'decimal:2',
            'date' => 'datetime',
            'traite_le' => 'datetime',
        ];
    }

    public function organisateur(): BelongsTo
    {
        return $this->belongsTo(Organisateur::class);
    }

    public function traitePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'traite_par');
    }

    public function montantFormate(): string
    {
        return (Devise::tryFrom((string) $this->devise) ?? Devise::CDF)->format($this->montant);
    }
}
