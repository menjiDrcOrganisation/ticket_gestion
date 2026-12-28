<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Payments\PaymentGatewayManager;
use App\Support\AdresseClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PaymentGatewayManager::class);
    }

    public function boot(): void
    {
        Schema::defaultStringLength(191);
        Carbon::setLocale('fr');
        Paginator::defaultView('components.bo.pagination');
        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        Gate::define('view-audit-logs', fn (User $user): bool => $user->isSuperAdmin());
        // Le super admin gère uniquement les comptes administrateurs ; les admins gèrent organisateurs et contrôleurs.
        Gate::define('manage-admins', fn (User $user): bool => $user->isSuperAdmin());

        // Seul le super administrateur choisit l'agrégateur de paiement (MaishaPay / FlexPay)
        Gate::define('manage-payment-gateways', fn (User $user): bool => $user->isSuperAdmin());
        // Opérations de gestion (créer, modifier, attribuer, valider…) : administrateurs uniquement.
        Gate::define('gerer', fn (User $user): bool => $user->isAdmin());

        Gate::define('manage-notifications', fn (User $user): bool => $user->isAdmin());
        Gate::define('view-notifications', fn (User $user): bool => $user->canSupervise());

        // Limiteurs de l'API, par adresse IP (plafonds : config/ratelimit.php), réponse 429 en JSON
        foreach (['api' => 'api', 'creation-evenement' => 'creation_evenement', 'paiement' => 'paiement', 'webhook-paiement' => 'webhook'] as $nom => $cle) {
            RateLimiter::for($nom, fn (Request $request): Limit => Limit::perMinute((int) config("ratelimit.{$cle}"))
                ->by(AdresseClient::pour($request))
                ->response(fn (Request $r, array $headers) => response()->json([
                    'success' => false,
                    'message' => 'Trop de requêtes, veuillez réessayer dans quelques instants.',
                ], 429, $headers)));
        }
        // Lancement d'un paiement : limité aussi par commande (anti-harcèlement USSD du client)
        RateLimiter::for('paiement-commande', fn (Request $r) => Limit::perMinute(6)->by(AdresseClient::pour($r).'|'.$r->route('reference')));
        RateLimiter::for('scan', fn (Request $r) => Limit::perMinute(180)->by((string) $r->user()?->id));
    }
}
