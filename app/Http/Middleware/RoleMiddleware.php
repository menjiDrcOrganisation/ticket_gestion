<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Usage : ->middleware('role:admin') ou 'role:organisateur,scanneur'.
 * Un compte désactivé est déconnecté immédiatement.
 */
class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Non authentifié.'], 401)
                : redirect()->guest(route('login'));
        }

        if (! $user->actif) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['email' => 'Ce compte est désactivé.']);
        }

        if (! in_array($user->role, $roles, true)) {
            abort(403, 'Accès refusé : vous n\'avez pas les permissions nécessaires.');
        }

        return $next($request);
    }
}
