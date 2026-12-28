<?php

namespace App\Models;

use App\Enums\EvenementStatut;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Evenement extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'organisateur_id',
        'organisateur_attribue_le',
        'scanneur_id',
        'type_evenement_id',
        'nom',
        'url_evenement',
        'date_debut',
        'date_fin',
        'adresse',
        'salle',
        'statut',
        'statut_motif',
        'statut_change_at',
        'heure_debut',
        'heure_fin',
        'mail_send_attempts',
        'mail_sent_at',
        'mail_queued_at',
        'last_mail_error',
    ];

    protected function casts(): array
    {
        return [
            'statut' => EvenementStatut::class,
            'date_debut' => 'datetime',
            'date_fin' => 'datetime',
            'statut_change_at' => 'datetime',
            'organisateur_attribue_le' => 'datetime',
            'mail_sent_at' => 'datetime',
            'mail_queued_at' => 'datetime',
        ];
    }

    public function organisateur(): BelongsTo
    {
        return $this->belongsTo(Organisateur::class);
    }

    /** Contrôleurs supplémentaires créés par l'organisateur pour l'aider à l'entrée. */
    public function controleursSupplementaires(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Scanneur::class)->withTimestamps();
    }

    public function scanneur(): BelongsTo
    {
        return $this->belongsTo(Scanneur::class);
    }

    public function typeEvenement(): BelongsTo
    {
        return $this->belongsTo(TypeEvenement::class, 'type_evenement_id');
    }

    public function typeBillets(): BelongsToMany
    {
        return $this->belongsToMany(TypeBillet::class, 'evenement_type_billets')
            ->withPivot(['id', 'nombre_billet', 'quantite_initiale', 'prix_unitaire', 'devise'])
            ->withTimestamps();
    }

    /** Catégories de billets (stock, prix, devise) — modèle pivot explicite. */
    public function tarifs(): HasMany
    {
        return $this->hasMany(EvenementTypeBillet::class);
    }

    public function ressource(): HasMany
    {
        return $this->hasMany(Ressource::class);
    }

    public function billets(): HasMany
    {
        return $this->hasMany(Billet::class, 'evenement_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'evenement_id');
    }

    public function scans(): HasMany
    {
        return $this->hasMany(Scan::class);
    }

    public function affiche(): ?string
    {
        $ressource = $this->relationLoaded('ressource')
            ? $this->ressource->sortByDesc('id')->first()
            : $this->ressource()->latest('id')->first();

        return $ressource?->photo_affiche;
    }

    public function afficheUrl(): string
    {
        $affiche = $this->affiche();

        if ($affiche && Storage::disk('public')->exists($affiche)) {
            return Storage::disk('public')->url($affiche);
        }

        return asset('brand/kimia-symbole-rouge.png');
    }

    public function scopeVisiblePublic(Builder $query): Builder
    {
        return $query->whereIn('statut', array_map(
            fn (EvenementStatut $s) => $s->value,
            array_filter(EvenementStatut::cases(), fn ($s) => $s->isPublic())
        ));
    }

    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        return match ($user->role) {
            'organisateur' => $query->where('organisateur_id', $user->organisateur?->id ?? 0),
            // Contrôleur principal de l'événement, ou contrôleur supplémentaire que l'organisateur lui a confié
            'scanneur' => $query->where(fn ($q) => $q->where('scanneur_id', $user->scanneur?->id ?? 0)
                ->orWhereHas('controleursSupplementaires', fn ($c) => $c->whereKey($user->scanneur?->id ?? 0))),
            default => $query,
        };
    }

    public function estAttribue(): bool
    {
        return $this->organisateur_id !== null;
    }

    public function canSell(): bool
    {
        if (! $this->estAttribue()) {
            return false;
        }

        if (! $this->statut?->canSell()) {
            return false;
        }

        return ! $this->date_fin || $this->date_fin->isFuture();
    }

    /** Un événement ayant enregistré au moins un paiement ne peut plus être supprimé. */
    public function hasSales(): bool
    {
        return $this->billets()->withTrashed()->exists()
            || $this->transactions()->whereIn('statut', \App\Enums\TransactionStatut::paidValues())->exists();
    }
}
