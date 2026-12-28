<?php

use App\Http\Controllers\PublicBilletController;
use App\Http\Controllers\Web\Admin\AuditLogController;
use App\Http\Controllers\Web\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Web\Admin\DemandeEvenementController;
use App\Http\Controllers\Web\Admin\DemandeRetraitAdminController;
use App\Http\Controllers\Web\Admin\EvenementController;
use App\Http\Controllers\Web\Admin\NotificationController;
use App\Http\Controllers\Web\Admin\OrganisateurController;
use App\Http\Controllers\Web\Admin\PaiementParametreController;
use App\Http\Controllers\Web\Admin\PortefeulleController;
use App\Http\Controllers\Web\Admin\ReferentielController;
use App\Http\Controllers\Web\Admin\TransactionController;
use App\Http\Controllers\Web\Admin\TypeBilletController;
use App\Http\Controllers\Web\Admin\TypeEvenementController;
use App\Http\Controllers\Web\Admin\UserController;
use App\Http\Controllers\Web\Organisateur\BilletController;
use App\Http\Controllers\Web\Organisateur\ControleurController;
use App\Http\Controllers\Web\Organisateur\DashboardController as OrganisateurDashboardController;
use App\Http\Controllers\Web\Organisateur\EventScannerController;
use App\Http\Controllers\Web\Organisateur\RetraitController;
use App\Http\Controllers\Web\Scanneur\ScanneController;
use App\Http\Controllers\Web\Shared\EvenementRapportController;
use App\Http\Controllers\Web\Shared\EvenementStatutController;
use App\Http\Controllers\Web\Shared\HomeController;
use App\Http\Controllers\Web\Shared\ProfileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Back-office Kimia Tickets
|--------------------------------------------------------------------------
| Chaque groupe déclare explicitement son rôle. Les mutations passent par
| le middleware « audit » (journal des actions sensibles).
*/

require __DIR__.'/auth.php';

// ---------------------------------------------------------------- Public : billet mobile (lien signé envoyé par email)
Route::middleware('signed')->group(function () {
    Route::get('/e-billet/{code}', [PublicBilletController::class, 'show'])->name('billets.public');
    Route::get('/e-billet/{code}/pdf', [PublicBilletController::class, 'pdf'])->name('billets.public.pdf');
});

// ---------------------------------------------------------------- Tous les comptes connectés
Route::middleware('auth')->group(function () {
    Route::get('/', [HomeController::class, 'home'])->name('home');
    Route::get('/dashboard', [HomeController::class, 'home'])->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('/evenements/{evenement}/rapport-pdf', [EvenementRapportController::class, 'download'])
        ->whereNumber('evenement')
        ->middleware('role:admin,super_admin,organisateur')
        ->name('evenements.rapport-pdf');
});

// ---------------------------------------------------------------- Back-office : consultation (administrateurs + super administrateur)
Route::middleware(['auth', 'role:admin,super_admin'])->group(function () {
    Route::get('dashboard/admin', [AdminDashboardController::class, 'index'])->name('dashboard.admin.viewDash');

    Route::get('evenements', [EvenementController::class, 'index'])->name('evenements.index');
    Route::get('evenements/rapport', [EvenementController::class, 'report'])->name('evenements.report');
    Route::get('evenements/{evenement}', [EvenementController::class, 'show'])->whereNumber('evenement')->name('evenements.show');
    Route::get('referentiels', [ReferentielController::class, 'index'])->name('referentiels.index');
    Route::get('type_billet', [TypeBilletController::class, 'index'])->name('type_billet.index');
    Route::get('type_billet/modele/{variante}', [TypeBilletController::class, 'modele'])
        ->whereIn('variante', ['standard', 'vip', 'invitation'])
        ->middleware('throttle:20,1')
        ->name('type_billet.modele');
    Route::get('type_evenements', [TypeEvenementController::class, 'index'])->name('typeEvenement.index');
    Route::get('dmd_events', [DemandeEvenementController::class, 'index'])->name('demandeEvenement.index');
    Route::get('dmd_events/rapport', [DemandeEvenementController::class, 'report'])->name('demandeEvenement.report');
    Route::get('admin/transactions', [TransactionController::class, 'index'])->name('transactions.index');

    Route::get('admin/transactions/rapport', [TransactionController::class, 'report'])->name('transactions.report');

    Route::get('admin/transactions/{transaction}', [TransactionController::class, 'show'])->name('transactions.show');
    Route::get('demande-retrait', [DemandeRetraitAdminController::class, 'index'])->name('dmd_retrait.index');
    Route::get('demande-retrait/rapport', [DemandeRetraitAdminController::class, 'report'])->name('dmd_retrait.report');
    Route::get('portefeuilles', [PortefeulleController::class, 'showMontantEvent'])->name('portefeulle.showMontantEvent');
    Route::get('portefeuilles/rapport', [PortefeulleController::class, 'report'])->name('portefeulle.report');
    Route::get('admin/organisateurs', [OrganisateurController::class, 'index'])->name('admin.organisateurs.index');
    Route::get('admin/notifications/rapport', [NotificationController::class, 'report'])->middleware('can:view-notifications')->name('admin.notifications.report');
    Route::get('admin/notifications', [NotificationController::class, 'index'])->middleware('can:view-notifications')->name('admin.notifications.index');

    // Comptes : le super admin gère les administrateurs, les admins gèrent organisateurs et contrôleurs (contrôle dans les requêtes)
    Route::middleware('audit')->group(function () {
        Route::get('/user', [UserController::class, 'index'])->name('user.index');
        Route::post('/user', [UserController::class, 'store'])->name('users.store');
        Route::put('/user/{user}', [UserController::class, 'update'])->name('users.update');
        Route::delete('/user/{user}', [UserController::class, 'destroy'])->name('users.destroy');

    });

    Route::get('admin/audit', [AuditLogController::class, 'index'])->middleware('can:view-audit-logs')->name('admin.audit.index');
});

// Paiements : accès exclusif au super-administrateur.
Route::middleware(['auth', 'role:super_admin', 'audit'])->group(function () {
    Route::get('admin/paiement', [PaiementParametreController::class, 'index'])->name('admin.paiement.index');
    Route::put('admin/paiement', [PaiementParametreController::class, 'update'])
        ->middleware('can:manage-payment-gateways')
        ->name('admin.paiement.update');
});

// ---------------------------------------------------------------- Back-office : gestion opérationnelle (administrateurs uniquement)
Route::middleware(['auth', 'role:admin', 'audit'])->group(function () {
    Route::prefix('admin/notifications')->name('admin.notifications.')->middleware('can:manage-notifications')->controller(NotificationController::class)->group(function () {
        Route::post('/', 'store')->name('store');
        Route::post('/{campaign}/send', 'send')->name('send');
        Route::post('/{campaign}/cancel', 'cancel')->name('cancel');
    });

    Route::prefix('evenements')->name('evenements.')->group(function () {
        Route::get('/create', [EvenementController::class, 'create'])->name('create');
        Route::get('/organisateur-lookup', [EvenementController::class, 'lookupOrganisateur'])->name('organisateurLookup');
        Route::post('/', [EvenementController::class, 'store'])->name('web.store');
        Route::get('/{evenement}/edit', [EvenementController::class, 'edit'])->name('edit');
        Route::put('/{evenement}', [EvenementController::class, 'update'])->name('update');
        Route::put('/{evenement}/tarifs', [EvenementController::class, 'updateTarifs'])->name('tarifs');
        Route::put('/{evenement}/organisateur', [EvenementController::class, 'attribuer'])->name('attribuer');
        Route::delete('/{evenement}', [EvenementController::class, 'destroy'])->name('destroy');
        Route::post('/{evenement}/resend-mail', [EvenementController::class, 'resendMail'])->name('resendMail');
    });

    Route::prefix('type_billet')->name('type_billet.')->group(function () {
        Route::post('/', [TypeBilletController::class, 'store'])->name('store');
        Route::put('/{typeBillet}', [TypeBilletController::class, 'update'])->name('update');
        Route::patch('/{typeBillet}/statut', [TypeBilletController::class, 'updateStatus'])->name('updateStatus');
    });

    Route::prefix('type_evenements')->name('typeEvenement.')->group(function () {
        Route::post('/', [TypeEvenementController::class, 'store'])->name('store');
        Route::put('/{typeEvenement}', [TypeEvenementController::class, 'update'])->name('update');
        Route::delete('/{typeEvenement}', [TypeEvenementController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('dmd_events')->name('demandeEvenement.')->group(function () {
        Route::post('/', [DemandeEvenementController::class, 'store'])->name('store');
        Route::put('/{demandeEvenement}', [DemandeEvenementController::class, 'update'])->name('update');
        Route::delete('/{demandeEvenement}', [DemandeEvenementController::class, 'destroy'])->name('destroy');
        Route::post('/{demandeEvenement}/change-status', [DemandeEvenementController::class, 'changeStatus'])->name('changeStatus');
    });

    Route::prefix('admin/transactions')->name('transactions.')->group(function () {
        Route::post('/{transaction}/force-generate', [TransactionController::class, 'forceGenerate'])->name('force-generate');
        Route::post('/{transaction}/reconcile', [TransactionController::class, 'reconcile'])->name('reconcile');
        Route::post('/{transaction}/resend-email', [TransactionController::class, 'resendEmail'])->name('resend-email');
        Route::post('/{transaction}/refund', [TransactionController::class, 'markAsRefunded'])->name('refund');
    });

    Route::patch('demande-retrait/{retrait}/statut', [DemandeRetraitAdminController::class, 'updateStatut'])->name('dmd_retrait.updateStatut');

    Route::prefix('admin/organisateurs')->name('admin.organisateurs.')->group(function () {
        Route::post('/', [OrganisateurController::class, 'store'])->name('store');
        Route::put('/{organisateur}', [OrganisateurController::class, 'update'])->name('update');
        Route::delete('/{organisateur}', [OrganisateurController::class, 'destroy'])->name('destroy');
    });
});

// ---------------------------------------------------------------- Administration + organisateur (contrôle par policy)
Route::middleware(['auth', 'role:admin,organisateur', 'audit'])->group(function () {
    Route::patch('/evenements/{evenement}/statut', [EvenementStatutController::class, 'update'])->name('evenements.updateStatus');
    Route::post('/billet/{billet}/regenerer', [BilletController::class, 'regenerer'])->name('billet.regenerer');
    Route::post('/billet/{billet}/renvoyer', [BilletController::class, 'renvoyer'])->name('billet.renvoyer');
    Route::delete('/billet/{billet}', [BilletController::class, 'annuler'])->name('billet.destroy');
});
Route::get('/billet/{billet}/pdf', [BilletController::class, 'pdf'])->middleware(['auth', 'role:admin,super_admin,organisateur'])->name('billet.pdf');

// ---------------------------------------------------------------- Organisateur
Route::middleware(['auth', 'role:organisateur'])->group(function () {
    Route::get('dashboard/organisateur', [OrganisateurDashboardController::class, 'index'])->name('dashboard_orginasateur.show');
    Route::get('billet', [BilletController::class, 'index'])->name('billet.all');
    Route::get('mes-evenements', [EventScannerController::class, 'index'])->name('event_scanner.index');
    Route::get('retrait', [RetraitController::class, 'index'])->name('retrait.index');
    Route::post('retrait', [RetraitController::class, 'store'])->middleware('audit')->name('retraits.store');

    // Contrôleurs supplémentaires créés par l'organisateur
    Route::get('controleurs', [ControleurController::class, 'index'])->name('controleurs.index');
    Route::middleware('audit')->group(function () {
        Route::post('controleurs', [ControleurController::class, 'store'])->name('controleurs.store');
        Route::put('controleurs/{scanneur}', [ControleurController::class, 'update'])->name('controleurs.update');
        Route::post('controleurs/{scanneur}/mot-de-passe', [ControleurController::class, 'reinitialiser'])->name('controleurs.reinitialiser');
        Route::delete('controleurs/{scanneur}', [ControleurController::class, 'destroy'])->name('controleurs.destroy');
    });
});

// ---------------------------------------------------------------- Contrôle d'accès (scan)
Route::middleware(['auth', 'role:admin,organisateur,scanneur'])->prefix('scanneur')->name('scanneur.')->group(function () {
    Route::get('/scanne', [ScanneController::class, 'showScanner'])->name('showScanner');
    Route::post('/scanne-preview', [ScanneController::class, 'previewScanne'])->middleware('throttle:scan')->name('previewScanne');
    Route::post('/scanne', [ScanneController::class, 'processScan'])->middleware('throttle:scan')->name('processScan');
    Route::get('/historique', [ScanneController::class, 'historique'])->name('historique');
    Route::get('/historique/rapport', [ScanneController::class, 'rapportHistorique'])->name('historique.report');
});
