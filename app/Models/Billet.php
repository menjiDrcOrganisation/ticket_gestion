<?php

namespace App\Models;

use App\Enums\BilletStatut;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Un billet = un achat. `quantite` = nombre d'entrées achetées,
 * `quantite_fictif` = nombre d'entrées encore disponibles au scan.
 */
class Billet extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUT_VALIDE = 'valide';

    public const STATUT_UTILISE = 'utilisee';

    public const STATUT_ANNULE = 'annule';

    protected $fillable = [
        'date_achat',
        'nom_auteur',
        'numero',
        'email',
        'billetImage',
        'code_billet',
        'statut',
        'quantite',
        'quantite_fictif',
        'evenement_id',
        'type_billet_id',
    ];

    protected function casts(): array
    {
        return [
            'statut' => BilletStatut::class,
            'date_achat' => 'datetime',
            'quantite' => 'integer',
            'quantite_fictif' => 'integer',
        ];
    }

    /** Code non devinable : KT- + 12 caractères (alphabet sans caractères ambigus). */
    public static function generateCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $code = 'KT-';
            for ($i = 0; $i < 12; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (static::withTrashed()->where('code_billet', $code)->exists());

        return $code;
    }

    public function evenement(): BelongsTo
    {
        return $this->belongsTo(Evenement::class)->withTrashed();
    }

    public function type_billet(): BelongsTo
    {
        return $this->belongsTo(TypeBillet::class);
    }

    public function transaction(): HasOne
    {
        return $this->hasOne(Transaction::class)->latestOfMany();
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function scans(): HasMany
    {
        return $this->hasMany(Scan::class);
    }

    /** Tarif de la catégorie pour l'événement du billet. */
    public function tarif(): ?EvenementTypeBillet
    {
        return EvenementTypeBillet::where('evenement_id', $this->evenement_id)
            ->where('type_billet_id', $this->type_billet_id)
            ->first();
    }

    public function estAnnule(): bool
    {
        return $this->statut === BilletStatut::ANNULE;
    }

    /** Un billet annulé a quantite_fictif = 0 sans avoir servi : seul un billet jamais utilisé peut être annulé. */
    public function entreesConsommees(): int
    {
        if ($this->estAnnule()) {
            return 0;
        }

        return max(0, (int) $this->quantite - (int) $this->quantite_fictif);
    }

    /** Référence courte imprimée sur le billet (N° 000247). */
    public function numeroAffiche(): string
    {
        return str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function pdfFilename(): string
    {
        $nom = Str::slug((string) ($this->nom_auteur ?: 'billet'), '_') ?: 'billet';

        return "billet_kimia_{$nom}_{$this->code_billet}.pdf";
    }
}
