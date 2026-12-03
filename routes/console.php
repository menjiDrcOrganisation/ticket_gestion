<?php

use App\Services\TicketPurchaseService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('transactions:expirer {--grace=10}', function (TicketPurchaseService $service) {
    $n = $service->expirerCommandes((int) $this->option('grace'));
    $this->info("{$n} commande(s) expirée(s), places remises en vente.");
})->purpose('Expire les commandes non payées et libère les places réservées');

Artisan::command('transactions:reconcilier', function (TicketPurchaseService $service) {
    $n = 0;
    \App\Models\Transaction::where('statut', \App\Enums\TransactionStatut::PAIEMENT_EN_COURS->value)
        ->where('payment_started_at', '<', now()->subMinutes(2))
        ->where('payment_started_at', '>', now()->subDay())
        ->orderBy('id')
        ->each(function ($tx) use ($service, &$n) {
            if ($service->reconcile($tx, 'planificateur')->isPaid()) {
                $n++;
            }
        });
    $this->info("{$n} paiement(s) confirmé(s) par réconciliation.");
})->purpose('Interroge les passerelles pour les paiements dont le callback n\'est pas arrivé');

Schedule::command('transactions:reconcilier')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('transactions:expirer')->everyMinute()->withoutOverlapping();
Schedule::command('notifications:dispatch-scheduled')->everyMinute()->withoutOverlapping();
