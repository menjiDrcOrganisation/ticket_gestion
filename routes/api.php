<?php

use App\Http\Controllers\Api\V1\BilletController;
use App\Http\Controllers\Api\V1\DemandeEvenementController;
use App\Http\Controllers\Api\V1\EvenementController;
use App\Http\Controllers\Api\V1\TransactionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 — consommée par le site public d'achat
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {
    Route::post('/demande-evenement', [DemandeEvenementController::class, 'storeDemande'])->middleware('throttle:creation-evenement');

    Route::prefix('evenements')->name('evenements.')->group(function () {
        Route::get('/', [EvenementController::class, 'getAll'])->name('api.getAll');
        Route::get('/{short_url}', [EvenementController::class, 'getEvenement'])->name('api.getEvenement');
        // Création réservée aux administrateurs (jeton Sanctum) : renvoie des identifiants de connexion.
        Route::post('/', [EvenementController::class, 'store'])->middleware(['throttle:creation-evenement', 'auth:sanctum', 'role:admin'])->name('api.store');
    });

    // Ancien achat direct : désactivé, remplacé par le processus transactions (initier → valider → callback).
    Route::post('/billet/achatBillet', [BilletController::class, 'achatbillet'])->middleware('throttle:paiement')->name('billet.achatbillet');
    

    Route::prefix('transactions')->name('transactions.')->group(function () {
        Route::get('/passerelles', [TransactionController::class, 'passerelles'])->name('passerelles');
        Route::post('/initier', [TransactionController::class, 'initier'])->middleware('throttle:paiement')->name('initier');
        Route::post('/callback', [TransactionController::class, 'callback'])->middleware('throttle:webhook-paiement')->withoutMiddleware('throttle:api')->name('callback');
        Route::post('/callback/{gateway}', [TransactionController::class, 'callback'])->middleware('throttle:webhook-paiement')->withoutMiddleware('throttle:api')
            ->whereIn('gateway', \App\Services\Payments\PaymentGatewayManager::available())->name('callback.gateway');
        Route::get('/{reference}/recapitulatif', [TransactionController::class, 'recapitulatif'])->name('recapitulatif');
        Route::post('/{reference}/valider-paiement', [TransactionController::class, 'validerPaiement'])->middleware(['throttle:paiement', 'throttle:paiement-commande'])->name('valider_paiement');
        Route::get('/{reference}/confirmation', [TransactionController::class, 'confirmation'])->name('confirmation');
        Route::post('/{reference}/email', [TransactionController::class, 'envoyerEmail'])->middleware('throttle:paiement-commande')->name('email');
        Route::get('/{reference}/download-billet', [TransactionController::class, 'telechargerBillet'])->name('download');
    });
});
