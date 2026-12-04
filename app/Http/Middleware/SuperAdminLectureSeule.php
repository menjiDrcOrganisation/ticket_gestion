<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Filet de sécurité : le super administrateur supervise, il n'intervient pas dans les opérations.
 * Toute requête d'écriture lui est refusée, sauf la gestion des comptes administrateurs
 * (contrôlée finement dans UserController), le choix de l'agrégateur de paiement et son propre profil.
 */
class SuperAdminLectureSeule
{
    private const AUTORISEES = [
        'logout', 'profile.update', 'password.update',
        'users.store', 'users.update', 'users.destroy',
        'admin.paiement.update', // bascule d'agrégateur (contrôlée par la gate manage-payment-gateways)
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->isSuperAdmin()
            && ! $request->isMethodSafe()
            && ! in_array($request->route()?->getName(), self::AUTORISEES, true)) {
            abort(403, 'Le super administrateur dispose d\'un accès en lecture seule : cette action relève des administrateurs.');
        }

        return $next($request);
    }
}
