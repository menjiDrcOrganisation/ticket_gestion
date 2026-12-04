<?php

namespace App\Services\Payments;

use App\Models\Parametre;
use App\Models\User;
use InvalidArgumentException;
use RuntimeException;

/**
 * Choix de l'agrégateur de paiement.
 *
 * - Passerelle par défaut et passerelles actives : réglées dans le back-office (Administration › Paiement),
 *   à défaut PAYMENT_GATEWAY du .env et toutes les passerelles connues.
 * - driver() charge n'importe quelle passerelle connue, même désactivée : les callbacks et vérifications
 *   des paiements déjà lancés doivent continuer d'aboutir après une bascule.
 */
class PaymentGatewayManager
{
    public const PARAM_DEFAUT = 'paiement.passerelle_defaut';

    public const PARAM_ACTIVES = 'paiement.passerelles_actives';

    private const LIBELLES = ['maishapay' => 'MaishaPay', 'flexpay' => 'FlexPay', 'fake' => 'Simulation (local)'];

    /** @var array<string, PaymentGateway> */
    private array $resolved = [];

    public function default(): PaymentGateway
    {
        return $this->driver($this->defaultName());
    }

    public function defaultName(): string
    {
        $reglage = Parametre::valeur(self::PARAM_DEFAUT);

        if (is_string($reglage) && in_array($reglage, self::available(), true)) {
            return $reglage;
        }

        return strtolower((string) config('kimia.payments.default', 'maishapay'));
    }

    /**
     * Passerelles proposées pour les nouveaux achats (la passerelle par défaut en fait toujours partie).
     *
     * @return array<int, string>
     */
    public function enabled(): array
    {
        $reglage = Parametre::valeur(self::PARAM_ACTIVES);
        $actives = is_array($reglage) ? array_values(array_intersect(self::available(), $reglage)) : self::available();

        $defaut = $this->defaultName();
        if (in_array($defaut, self::available(), true) && ! in_array($defaut, $actives, true)) {
            $actives[] = $defaut;
        }

        return $actives;
    }

    public function driver(?string $name): PaymentGateway
    {
        $name = strtolower((string) ($name ?: $this->defaultName()));

        return $this->resolved[$name] ??= match ($name) {
            'maishapay' => new MaishaPayGateway((array) config('kimia.payments.maishapay')),
            'flexpay' => new FlexPayGateway((array) config('kimia.payments.flexpay')),
            'fake' => $this->fake(),
            default => throw new InvalidArgumentException("Passerelle de paiement inconnue : {$name}"),
        };
    }

    /**
     * Réglages manquants pour encaisser réellement avec cette passerelle.
     *
     * @return array<string, string>
     */
    public function missingConfiguration(string $name): array
    {
        $manquants = $this->driver($name)->missingConfiguration() + $this->contraintesEnvironnement($name);

        // En local, le mode assoupli accepte le callback sans vérification fournisseur.
        if (app()->environment('local') && config('kimia.payments.relaxed_local_callback')) {
            unset($manquants['verification']);
        }

        return $manquants;
    }

    /**
     * Contraintes qui ne dépendent pas d'un identifiant manquant mais d'une configuration dangereuse.
     *
     * @return array<string, string>
     */
    private function contraintesEnvironnement(string $name): array
    {
        if ($name === 'fake') {
            return [];
        }

        $cfg = (array) config("kimia.payments.{$name}");
        $erreurs = [];

        // FlexPay ne signe pas ses callbacks : un secret ferait rejeter (401) tous les callbacks.
        if ($name === 'flexpay' && ! empty($cfg['callback_secret'])) {
            $erreurs['FLEXPAY_CALLBACK_SECRET'] = 'Secret de callback renseigné alors que FlexPay ne signe pas ses callbacks : il doit rester vide';
        }

        if (! app()->environment('production')) {
            return $erreurs;
        }

        if ($name === 'maishapay' && (string) ($cfg['mode'] ?? '1') !== '1') {
            $erreurs['MOBILE_MONEY_GATEWAY_MODE'] = 'Mode test MaishaPay actif en production (doit valoir 1)';
        }

        $urls = $name === 'flexpay' ? ['payment_url', 'check_url'] : ['url', 'verify_url'];
        foreach ($urls as $cle) {
            if (! empty($cfg[$cle]) && ! str_starts_with(strtolower((string) $cfg[$cle]), 'https://')) {
                $erreurs["url_{$cle}"] = "URL fournisseur non sécurisée ({$cle}) : HTTPS obligatoire en production";
            }
        }

        $base = (string) (config('kimia.payments.callback_base_url') ?: config('app.url'));
        $hote = strtolower((string) parse_url($base, PHP_URL_HOST));
        if (! str_starts_with(strtolower($base), 'https://') || $hote === '' || in_array($hote, ['localhost', '127.0.0.1'], true)) {
            $erreurs['callback'] = "URL de callback injoignable par l'agrégateur (APP_URL ou PAYMENT_CALLBACK_BASE_URL doit être en HTTPS public)";
        }

        return $erreurs;
    }

    public function isReady(string $name): bool
    {
        return $this->missingConfiguration($name) === [];
    }

    public static function label(string $name): string
    {
        return self::LIBELLES[$name] ?? ucfirst($name);
    }

    /** @param array<int, string> $actives */
    public function enregistrer(string $defaut, array $actives, ?User $par = null): void
    {
        $actives = array_values(array_intersect(self::available(), array_unique([...$actives, $defaut])));

        Parametre::definir(self::PARAM_ACTIVES, $actives, $par);
        Parametre::definir(self::PARAM_DEFAUT, $defaut, $par);
    }

    /** @return array<int, string> */
    public static function available(): array
    {
        return self::fakeAllowed() ? ['maishapay', 'flexpay', 'fake'] : ['maishapay', 'flexpay'];
    }

    /** Paiement simulé : uniquement en local et dans les tests automatisés (jamais en staging ni en production). */
    public static function fakeAllowed(): bool
    {
        return app()->environment(['local', 'testing']);
    }

    private function fake(): FakeGateway
    {
        if (! self::fakeAllowed()) {
            throw new RuntimeException('La passerelle simulée est réservée au développement local.');
        }

        return new FakeGateway;
    }
}
