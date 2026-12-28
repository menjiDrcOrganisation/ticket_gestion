<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Réglage de plateforme modifiable depuis le back-office.
 * Lecture mise en cache ; si la table n'existe pas encore (déploiement en cours), on renvoie la valeur par défaut.
 */
class Parametre extends Model
{
    private const CACHE_KEY = 'parametres.tous';

    protected $table = 'parametres';

    protected $fillable = ['cle', 'valeur', 'modifie_par'];

    protected $casts = ['valeur' => 'array'];

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'modifie_par');
    }

    public static function valeur(string $cle, mixed $defaut = null): mixed
    {
        $tous = self::tous();

        return array_key_exists($cle, $tous) ? $tous[$cle] : $defaut;
    }

    public static function definir(string $cle, mixed $valeur, ?User $par = null): self
    {
        // La valeur est enveloppée pour que les scalaires (chaîne, booléen) passent par le cast JSON.
        $parametre = self::updateOrCreate(['cle' => $cle], ['valeur' => ['v' => $valeur], 'modifie_par' => $par?->id]);
        Cache::forget(self::CACHE_KEY);

        return $parametre;
    }

    /** @return array<string, mixed> */
    private static function tous(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, fn () => self::query()->get(['cle', 'valeur'])
                ->mapWithKeys(fn (self $p) => [$p->cle => $p->valeur['v'] ?? null])
                ->all());
        } catch (Throwable) {
            return [];
        }
    }
}
