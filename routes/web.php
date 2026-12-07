<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ConfigurationController;
use App\Http\Controllers\Admin\OrganizationController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AnalysisDecisionController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\EquipmentController;
use App\Http\Controllers\InterventionController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PreventiveController;
use App\Http\Controllers\Public\PublicReportController;
use App\Http\Controllers\Public\TrackingController;
use App\Http\Controllers\QrCodeController;
use App\Http\Controllers\RequestController;
use App\Http\Controllers\RuleController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SparePartController;
use App\Support\Permissions;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Accueil public : scanner le QR code d'un appareil ou se connecter.
Route::get('/', fn () => auth()->check() ? redirect(Permissions::home(auth()->user())) : Inertia::render('Public/Home'))->name('home');

/*
|--------------------------------------------------------------------------
| Accès public par QR code (sans compte)
|--------------------------------------------------------------------------
*/
Route::prefix('qr')->name('public.')->group(function () {
    Route::get('e/{token}', [PublicReportController::class, 'equipment'])->name('equipment');
    Route::get('o/{token}', [PublicReportController::class, 'organization'])->name('organization');
    Route::post('questions', [PublicReportController::class, 'questions'])->middleware('throttle:60,1')->name('questions');
    Route::post('signaler', [PublicReportController::class, 'store'])->middleware('throttle:public-report')->name('store');
});
Route::get('suivi/{token}', [TrackingController::class, 'show'])->name('public.track');
Route::post('suivi/{token}/messages', [TrackingController::class, 'message'])->middleware('throttle:public-report')->name('public.track.message');

/*
|--------------------------------------------------------------------------
| Authentification
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('connexion', [LoginController::class, 'create'])->name('login');
    Route::post('connexion', [LoginController::class, 'store'])->middleware('throttle:login');
    Route::get('mot-de-passe-oublie', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('mot-de-passe-oublie', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('reinitialiser/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('reinitialiser', [PasswordResetController::class, 'update'])->name('password.update');
});
Route::post('deconnexion', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

/*
|--------------------------------------------------------------------------
| Plateforme (comptes)
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function () {
    Route::get('tableau-de-bord', DashboardController::class)->middleware('can:dashboard.view')->name('dashboard');
    Route::get('recherche', SearchController::class)->name('search');

    // Notifications
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/{id}/ouvrir', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('notifications/tout-lire', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::put('notifications/canaux', [NotificationController::class, 'channels'])->middleware('can:settings.manage')->name('notifications.channels');

    // Parc des équipements
    Route::get('equipements', [EquipmentController::class, 'index'])->name('equipment.index');
    Route::get('equipements/export', [EquipmentController::class, 'export'])->name('equipment.export');
    Route::middleware('can:equipment.manage')->group(function () {
        Route::get('equipements/nouveau', [EquipmentController::class, 'create'])->name('equipment.create');
        Route::post('equipements', [EquipmentController::class, 'store'])->name('equipment.store');
        Route::get('equipements/{equipment}/modifier', [EquipmentController::class, 'edit'])->name('equipment.edit');
        Route::put('equipements/{equipment}', [EquipmentController::class, 'update'])->name('equipment.update');
        Route::delete('equipements/{equipment}', [EquipmentController::class, 'destroy'])->name('equipment.destroy');
        Route::post('equipements/{equipment}/qr/regenerer', [QrCodeController::class, 'regenerateEquipment'])->name('equipment.qr.regenerate');
    });
    Route::get('equipements/{equipment}', [EquipmentController::class, 'show'])->name('equipment.show');
    Route::get('equipements/{equipment}/etiquette', [QrCodeController::class, 'equipmentLabel'])->name('equipment.label');
    Route::get('equipements/{equipment}/qr.svg', [QrCodeController::class, 'equipmentSvg'])->name('equipment.qr');

    // Documents
    Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
    Route::post('documents', [DocumentController::class, 'store'])->middleware('can:equipment.manage')->name('documents.store');
    Route::get('documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
    Route::get('documents/{document}/fichier', [DocumentController::class, 'file'])->name('documents.file');
    Route::put('documents/{document}', [DocumentController::class, 'update'])->middleware('can:equipment.manage')->name('documents.update');
    Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->middleware('can:equipment.manage')->name('documents.destroy');

    // Demandes
    Route::get('demandes', [RequestController::class, 'index'])->name('requests.index');
    Route::get('demandes/export', [RequestController::class, 'export'])->name('requests.export');
    Route::get('signaler', [RequestController::class, 'create'])->middleware('can:requests.create')->name('requests.create');
    Route::post('signaler/questions', [RequestController::class, 'questions'])->name('requests.questions');
    Route::post('demandes', [RequestController::class, 'store'])->middleware('can:requests.create')->name('requests.store');
    Route::get('demandes/{maintenanceRequest}', [RequestController::class, 'show'])->name('requests.show');
    Route::get('demandes/{maintenanceRequest}/pieces-jointes/{attachment}', [RequestController::class, 'attachment'])->name('requests.attachment');
    Route::post('demandes/{maintenanceRequest}/messages', [RequestController::class, 'message'])->name('requests.message');
    Route::middleware('can:requests.manage')->group(function () {
        Route::put('demandes/{maintenanceRequest}/statut', [RequestController::class, 'status'])->name('requests.status');
        Route::put('demandes/{maintenanceRequest}/priorite', [RequestController::class, 'priority'])->name('requests.priority');
        Route::put('demandes/{maintenanceRequest}/technicien', [RequestController::class, 'assign'])->name('requests.assign');
        Route::post('demandes/{maintenanceRequest}/reanalyser', [RequestController::class, 'reanalyse'])->name('requests.reanalyse');
    });
    Route::post('analyses/{analysis}/decision', AnalysisDecisionController::class)->middleware('can:diagnosis.validate')->name('analyses.decide');

    // Interventions
    Route::middleware('can:diagnosis.validate')->group(function () {
        Route::get('interventions/nouvelle', [InterventionController::class, 'create'])->name('interventions.create');
        Route::post('interventions', [InterventionController::class, 'store'])->name('interventions.store');
    });

    // Maintenance préventive
    Route::get('preventif', [PreventiveController::class, 'index'])->name('preventive.index');
    Route::get('preventif/export', [PreventiveController::class, 'export'])->name('preventive.export');
    Route::middleware('can:preventive.manage')->group(function () {
        Route::post('preventif', [PreventiveController::class, 'store'])->name('preventive.store');
        Route::put('preventif/{plan}', [PreventiveController::class, 'update'])->name('preventive.update');
        Route::put('preventif-alertes', [PreventiveController::class, 'alerts'])->name('preventive.alerts');
    });

    // Base de connaissances
    Route::get('connaissances', [RuleController::class, 'index'])->name('rules.index');
    Route::middleware('can:rules.manage')->group(function () {
        Route::post('connaissances', [RuleController::class, 'store'])->name('rules.store');
        Route::put('connaissances/{rule}', [RuleController::class, 'update'])->name('rules.update');
        Route::put('connaissances/{rule}/statut', [RuleController::class, 'status'])->name('rules.status');
        Route::put('retours/{feedback}', [RuleController::class, 'processFeedback'])->name('rules.feedback');
    });

    // Assistant documentaire (IA limitée à la documentation de la plateforme)
    Route::middleware('can:assistant.use')->group(function () {
        Route::get('assistant', [AssistantController::class, 'index'])->name('assistant.index');
        Route::post('assistant/question', [AssistantController::class, 'ask'])->middleware('throttle:assistant')->name('assistant.ask');
    });

    // Pièces de rechange
    Route::get('pieces', [SparePartController::class, 'index'])->name('parts.index');
    Route::middleware('can:parts.manage')->group(function () {
        Route::post('pieces', [SparePartController::class, 'store'])->name('parts.store');
        Route::put('pieces/{part}', [SparePartController::class, 'update'])->name('parts.update');
        Route::post('pieces/{part}/mouvements', [SparePartController::class, 'movement'])->name('parts.movement');
    });

    // Administration
    Route::middleware('can:users.manage')->prefix('administration')->name('admin.')->group(function () {
        Route::get('/', [AdminController::class, 'index'])->name('index');
        Route::post('sauvegarde', [AdminController::class, 'backup'])->name('backup');
        Route::post('comptes', [UserController::class, 'store'])->name('users.store');
        Route::put('comptes/{user}', [UserController::class, 'update'])->name('users.update');
        Route::post('comptes/{user}/mot-de-passe', [UserController::class, 'resetPassword'])->name('users.password');
    });

    // Configuration : établissements (et leurs QR codes) et catégories d'équipement
    Route::middleware('can:settings.manage')->prefix('configuration')->name('config.')->group(function () {
        Route::get('/', [ConfigurationController::class, 'index'])->name('index');
        Route::post('etablissements', [OrganizationController::class, 'store'])->name('organizations.store');
        Route::put('etablissements/{organization}', [OrganizationController::class, 'update'])->name('organizations.update');
        Route::delete('etablissements/{organization}', [OrganizationController::class, 'destroy'])->name('organizations.destroy');
        Route::post('etablissements/{organization}/qr/regenerer', [QrCodeController::class, 'regenerateOrganization'])->name('organizations.qr.regenerate');
        Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::put('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
    });
    Route::middleware('can:equipment.manage')->group(function () {
        Route::get('etablissements/{organization}/etiquettes', [QrCodeController::class, 'organizationLabels'])->name('organizations.labels');
        Route::get('etablissements/{organization}/qr.svg', [QrCodeController::class, 'organizationSvg'])->name('organizations.qr');
    });
});
