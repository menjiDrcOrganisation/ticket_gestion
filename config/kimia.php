<?php

return [
    // URL du site public d'achat (le lien envoyé aux organisateurs : {achat_url}/{url_evenement})
    'achat_url' => rtrim((string) env('ACHAT_URL', 'https://kimiaticket.com'), '/'),

    // Commission plateforme appliquée sur les ventes encaissées (0.10 = 10 %). À confirmer avec la direction.
    'commission_rate' => (float) env('KIMIA_COMMISSION_RATE', 0),

    // Domaine technique des comptes contrôleurs générés automatiquement (jamais un domaine réel type gmail.com)
    'scanner_email_domain' => env('SCANNEUR_EMAIL_DOMAIN', env('KIMIA_SCANNER_EMAIL_DOMAIN', 'scanneur.kimiaticket.com')),

    'support' => [
        'email' => env('KIMIA_SUPPORT_EMAIL', 'support@kimiaticket.com'),
        'phone' => env('KIMIA_SUPPORT_PHONE', '+243 84 747 374 5'),
        'whatsapp' => env('KIMIA_SUPPORT_WHATSAPP', '0893 572 418'),
        'site' => env('KIMIA_SITE', 'kimiaticket.com'),
    ],

    // Modèle de billet selon la catégorie (mots-clés, insensibles à la casse). Par défaut : « standard ».
    'billet_variantes' => [
        'invitation' => ['invitation', 'invité', 'invite', 'gratuit', 'protocole'],
        'vip' => ['vip', 'vvip', 'premium', 'tribune', 'gold', 'platinum'],
    ],

    // Durée de réservation des places pendant le paiement (minutes)
    'reservation_minutes' => (int) env('KIMIA_RESERVATION_MINUTES', 20),

    // Nombre maximal d'entrées par achat
    'max_billets_par_achat' => (int) env('KIMIA_MAX_BILLETS_PAR_ACHAT', 20),

    'exchange_rate' => [
        'url' => env('EXCHANGE_RATE_URL', 'https://api.exchangerate-api.com/v4/latest/USD'),
        // Taux de secours USD → CDF si l'API est indisponible
        'fallback_usd_cdf' => (float) env('EXCHANGE_RATE_FALLBACK_USD_CDF', 2800),
        'cache_minutes' => (int) env('EXCHANGE_RATE_CACHE_MINUTES', 60),
    ],

    'payments' => [
        // Passerelle par défaut : maishapay | flexpay | fake (fake = local/tests uniquement)
        'default' => env('PAYMENT_GATEWAY', 'maishapay'),

        // Secondes qu'un callback attend si la même commande est déjà en cours de traitement (cron, autre callback).
        'lock_wait' => (int) env('PAYMENT_LOCK_WAIT', 10),

        // URL publique de base pour les callbacks (si l'app est derrière un tunnel/proxy)
        'callback_base_url' => env('PAYMENT_CALLBACK_BASE_URL', env('MOBILE_MONEY_CALLBACK_BASE_URL')),

        // Opérateurs Mobile Money acceptés
        'services' => ['MPESA', 'ORANGE', 'AIRTEL', 'AFRIMONEY'],

        'maishapay' => [
            'mode' => env('MOBILE_MONEY_GATEWAY_MODE', '1'), // 0 = test, 1 = production
            'url' => env('MOBILE_MONEY_URL'),
            'verify_url' => env('MOBILE_MONEY_VERIFY_URL'),
            'public_key' => env('MOBILE_MONEY_GATEWAY_MODE', '1') === '0' ? env('MAISHAPAY_PUBLIC_KEY_TEST') : env('MAISHAPAY_PUBLIC_KEY_PROD'),
            'secret_key' => env('MOBILE_MONEY_GATEWAY_MODE', '1') === '0' ? env('MAISHAPAY_SECRET_KEY_TEST') : env('MAISHAPAY_SECRET_KEY_PROD'),
            'callback_secret' => env('MOBILE_MONEY_CALLBACK_SECRET'),
            // Secondes d'attente à l'initiation : rester sous le délai du proxy du site public (30 s).
            'timeout' => (int) env('MAISHAPAY_TIMEOUT', 15),
        ],

        'flexpay' => [
            'merchant' => env('FLEXPAY_MERCHANT'),
            'token' => env('FLEXPAY_TOKEN'),
            'payment_url' => env('FLEXPAY_PAYMENT_URL', 'https://corporateapi.flexpay.cd/api/rest/v1/paymentService'),
            'check_url' => env('FLEXPAY_CHECK_URL', 'https://apicheck.flexpaie.com/api/rest/v1/check'),
            'callback_secret' => env('FLEXPAY_CALLBACK_SECRET'),
            'timeout' => (int) env('FLEXPAY_TIMEOUT', 30),
        ],

        // Callback accepté sans vérification fournisseur : UNIQUEMENT en local, jamais en production
        'relaxed_local_callback' => (bool) env('MOBILE_MONEY_RELAXED_LOCAL_CALLBACK', false),
    ],
];
