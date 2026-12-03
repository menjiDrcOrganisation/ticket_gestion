<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Scanneur extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'organisateur_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Événements dont il est le contrôleur principal (créé avec l'événement). */
    public function evenements(): HasMany
    {
        return $this->hasMany(Evenement::class);
    }

    /** Organisateur qui a créé ce contrôleur supplémentaire (null pour un contrôleur principal). */
    public function organisateur(): BelongsTo
    {
        return $this->belongsTo(Organisateur::class);
    }

    /** Événements que l'organisateur lui a confiés en renfort. */
    public function evenementsConfies(): BelongsToMany
    {
        return $this->belongsToMany(Evenement::class)->withTimestamps();
    }
}
