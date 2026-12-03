<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Scan extends Model
{
    public const UPDATED_AT = null;

    public const ACCEPTE = 'accepte';

    public const REFUSE = 'refuse';

    protected $fillable = [
        'billet_id', 'evenement_id', 'user_id', 'code_scanne', 'quantite',
        'resultat', 'motif', 'restant_apres', 'ip_address', 'user_agent', 'created_at',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function billet(): BelongsTo
    {
        return $this->belongsTo(Billet::class)->withTrashed();
    }

    public function evenement(): BelongsTo
    {
        return $this->belongsTo(Evenement::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
