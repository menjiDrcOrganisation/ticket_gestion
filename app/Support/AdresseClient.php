<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Adresse IP utilisée par les limiteurs de l'API.
 *
 * Le site public relaie les appels des acheteurs depuis son propre serveur : sans précaution, tous partagent
 * la même IP, donc le même quota. Il transmet l'IP de l'acheteur, crue uniquement avec le secret partagé
 * (sinon n'importe qui pourrait changer d'IP à chaque requête et contourner les limites).
 */
class AdresseClient
{
    public const ENTETE_IP = 'X-Kimia-Client-Ip';

    public const ENTETE_SECRET = 'X-Kimia-Proxy-Secret';

    public static function pour(Request $request): string
    {
        $secret = (string) config('ratelimit.proxy_secret');
        $ip = (string) $request->header(self::ENTETE_IP);

        if ($secret !== ''
            && hash_equals($secret, (string) $request->header(self::ENTETE_SECRET))
            && filter_var($ip, FILTER_VALIDATE_IP) !== false) {
            return $ip;
        }

        return (string) $request->ip();
    }
}
