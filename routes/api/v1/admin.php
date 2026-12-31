<?php

use App\Domains\Content\Presentation\Api\V1\Admin\GlossaryController;
use App\Domains\Booking\Presentation\Api\V1\Admin\EnrollmentController as BookingEnrollmentController;
use App\Domains\Announcement\Presentation\Api\V1\Admin\AnnouncementController;
use App\Domains\Audit\Presentation\Api\V1\Admin\ActivityLogController;
use App\Domains\Booking\Presentation\Api\V1\Admin\BookingController;
use App\Domains\Booking\Presentation\Api\V1\Admin\BookingDashboardController;
use App\Domains\Booking\Presentation\Api\V1\Admin\BookingQuoteController;
use App\Domains\Booking\Presentation\Api\V1\Admin\DashboardController;
use App\Domains\Booking\Presentation\Api\V1\Admin\PricingSettingsController;
use App\Domains\Finance\Presentation\Api\V1\Admin\CommissionController;
use App\Domains\Finance\Presentation\Api\V1\Admin\DisbursementController;
use App\Domains\Finance\Presentation\Api\V1\Admin\FinanceDashboardController;
use App\Domains\Finance\Presentation\Api\V1\Admin\ContractPaymentGenerationController;
use App\Domains\Finance\Presentation\Api\V1\Admin\PaymentController;
use App\Domains\Finance\Presentation\Api\V1\Admin\RemunerationStatementController;
use App\Domains\Fleet\Presentation\Api\V1\Admin\OwnerController;
use App\Domains\Fleet\Presentation\Api\V1\Admin\VehicleController;
use App\Domains\Fleet\Presentation\Api\V1\Admin\VehicleDashboardController;
use App\Domains\Fleet\Presentation\Api\V1\Admin\InternalAssignmentController;
use App\Domains\Fleet\Presentation\Api\V1\Admin\VehicleContractController;
use App\Domains\Fleet\Presentation\Api\V1\Admin\PreparationStepController;
use App\Domains\Fleet\Presentation\Api\V1\Admin\PreparationStepSettingsController;
use App\Domains\Booking\Presentation\Api\V1\Admin\PopularPlaceController;
use App\Domains\Fleet\Presentation\Api\V1\Admin\VehicleContractSettingsController;
use App\Domains\Identity\Presentation\Api\V1\Admin\RoleController;
use App\Domains\Identity\Presentation\Api\V1\Admin\UserController;
use App\Domains\Workforce\Presentation\Api\V1\Admin\DriverDashboardController;
use App\Domains\Workforce\Presentation\Api\V1\Admin\DriverContractController;
use App\Domains\Workforce\Presentation\Api\V1\Admin\DriverController;
use App\Domains\Workforce\Presentation\Api\V1\Admin\LeaveController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 — espace administration
|--------------------------------------------------------------------------
|
| Même triple garde que les espaces agent et propriétaire :
|
|   - `auth:sanctum` : il faut un jeton valide ;
|   - `abilities:admin` : ce jeton doit avoir été émis POUR un compte administrateur.
|     C'est plus fort qu'un contrôle de `users.profil` — la restriction voyage avec la
|     crédence, et un jeton d'agent ne peut pas servir ici même si le compte changeait
|     de profil ;
|   - `permission:xxx` : le droit métier proprement dit, route par route.
|
| ⚠️ Le profil `admin` recouvre DEUX rôles très différents. `admin` porte 62 permissions,
| `lecteur` — libellé « Utilisateur » en production — en porte 41, dont 27 écritures. Ce
| n'est donc PAS un rôle en lecture seule, malgré son nom. La garde route par route est
| ce qui les distingue : ne jamais s'appuyer sur `profil:admin` seul pour protéger une
| écriture.
|
| ⚠️ La barre latérale Blade, elle, n'est gardée que par `profil === 'admin'` et propose
| donc à un `lecteur` des liens qu'il ne peut pas ouvrir. La navigation du front Nuxt se
| construisant sur les permissions EFFECTIVES, elle lui en montrera moins — c'est voulu :
| un menu qui ne mène jamais à un refus.
|
*/

Route::middleware(['token.fresh', 'auth:sanctum', 'abilities:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/dashboard', DashboardController::class)
            ->middleware('permission:view-dashboard')
            ->name('dashboard');

        /*
         * Les blocs du tableau de bord : une lecture chacun, dans le domaine qui tient la donnée.
         *
         * ⚠️ Deux droits à la fois, donc deux `permission:` : dans un seul, la virgule veut dire OU.
         * Un bloc qui mêle plusieurs droits ne porte ici que `view-dashboard` et ne rend que ce que
         * l'administrateur peut voir.
         */
        Route::middleware('permission:view-dashboard')->prefix('dashboard')->name('dashboard.')->group(function () {
            Route::get('/todo', [BookingDashboardController::class, 'todo'])->name('todo');
            Route::get('/drivers', DriverDashboardController::class)->middleware('permission:view-drivers')->name('drivers');
            Route::get('/vehicles', VehicleDashboardController::class)->middleware('permission:view-vehicles')->name('vehicles');
            Route::middleware('permission:view-bookings')->controller(BookingDashboardController::class)->group(function () {
                Route::get('/bookings', 'bookings')->name('bookings');
                Route::get('/subscriptions', 'subscriptions')->name('subscriptions');
                Route::get('/trips', 'trips')->name('trips');
                Route::get('/trips/path', 'tripPath')->name('trips.path');
            });
            Route::get('/finance', [FinanceDashboardController::class, 'index'])->name('finance');
            Route::get('/finance/{measure}', [FinanceDashboardController::class, 'show'])->name('finance.show');
        });

        /*
         * Les agents — ex-Admin\DriverController.
         *
         * ⚠️ `{driver}` est l'identifiant de l'AGENT (`drivers.id`), comme pour les
         * pauses — pas celui de son compte (`users.id`) que prend le Blade.
         *
         * ⚠️ Les deux routes `owners-for-*` sont déclarées AVANT `/drivers/{driver}` :
         * sinon Laravel confronterait « owners-for-new-contract » au paramètre
         * `{driver}` en premier, et chercherait un agent dont l'identifiant est
         * « owners-for-new-contract ». Même piège que `bookings/assignable-drivers`.
         *
         * Le sélecteur propriétaire/véhicule sert À LA FOIS la création (create-drivers)
         * et l'édition (edit-drivers) : d'où l'OR sur les deux permissions.
         */
        Route::middleware('permission:create-drivers,edit-drivers')->group(function () {
            Route::get('/drivers/owners-for-new-contract', [DriverController::class, 'ownersForNewContract'])
                ->name('drivers.owners-for-new-contract');
            Route::get('/drivers/owners-for-renewal', [DriverController::class, 'ownersForRenewal'])
                ->name('drivers.owners-for-renewal');
        });

        /*
         * Les menus « Agent » et « Propriétaire » des listes, chargés à leur première ouverture. Chaque
         * page qui les montre suffit à les lire : un nom et un repère, ni téléphone ni e-mail.
         */
        Route::get('/filter-options/drivers', [DriverController::class, 'filterOptions'])
            ->middleware('permission:view-drivers,view-bookings,view-payments,view-commissions')->name('filter-options.drivers');
        Route::get('/filter-options/owners', [OwnerController::class, 'filterOptions'])
            ->middleware('permission:view-owners,view-vehicles')->name('filter-options.owners');

        Route::middleware('permission:view-drivers')->group(function () {
            Route::get('/drivers', [DriverController::class, 'index'])->name('drivers.index');
            Route::get('/drivers/{driver}', [DriverController::class, 'show'])->name('drivers.show');
        });

        // Le compte d'un agent : l'administrateur seul (2026-10-21). La disponibilité,
        // elle, ne se règle plus à la main — `SyncDriverAvailability` la décide.
        Route::post('/drivers/{driver}/toggle-status', [DriverController::class, 'toggleStatus'])
            ->middleware('permission:manage-driver-accounts')->name('drivers.toggle-status');

        Route::post('/drivers', [DriverController::class, 'store'])
            ->middleware('permission:create-drivers')
            ->name('drivers.store');

        Route::middleware('permission:edit-drivers')->group(function () {
            Route::put('/drivers/{driver}', [DriverController::class, 'update'])->name('drivers.update');
            Route::patch('/drivers/{driver}', [DriverController::class, 'update']);
            Route::post('/drivers/{driver}/password', [DriverController::class, 'updatePassword'])
                ->name('drivers.update-password');
        });

        Route::delete('/drivers/{driver}', [DriverController::class, 'destroy'])
            ->middleware('permission:delete-drivers')
            ->name('drivers.destroy');

        /*
         * Les propriétaires — ex-Admin\OwnerController.
         *
         * ⚠️ Le Blade n'exigeait AUCUNE permission sur `/admin/owners` : les quatre
         * `*-owners` ont été ajoutées au catalogue le 2026-09-25 pour ces routes. Rejouer
         * le seeder de référence après déploiement.
         *
         * ⚠️ `available-vehicles` est déclarée AVANT `/owners/{owner}` — même piège que
         * `bookings/assignable-drivers`. Elle sert à la création ET à l'édition.
         */
        Route::get('/owners/available-vehicles', [OwnerController::class, 'availableVehicles'])
            ->middleware('permission:create-owners,edit-owners')
            ->name('owners.available-vehicles');

        Route::middleware('permission:view-owners')->group(function () {
            Route::get('/owners', [OwnerController::class, 'index'])->name('owners.index');
            Route::get('/owners/{owner}', [OwnerController::class, 'show'])->name('owners.show');
            Route::get('/owners/{owner}/dossier', [OwnerController::class, 'dossier'])->whereUuid('owner')->name('owners.dossier');
        });

        Route::post('/owners', [OwnerController::class, 'store'])
            ->middleware('permission:create-owners')
            ->name('owners.store');

        Route::middleware('permission:edit-owners')->group(function () {
            Route::put('/owners/{owner}', [OwnerController::class, 'update'])->name('owners.update');
            // L'administrateur seul (2026-10-28), comme le compte d'un agent.
            Route::post('/owners/{owner}/toggle-status', [OwnerController::class, 'setStatus'])
                ->middleware('permission:manage-owner-accounts')->name('owners.toggle-status');
            Route::post('/owners/{owner}/password', [OwnerController::class, 'updatePassword'])
                ->name('owners.update-password');
        });

        Route::delete('/owners/{owner}', [OwnerController::class, 'destroy'])
            ->middleware('permission:delete-owners')
            ->name('owners.destroy');

        /*
         * Les véhicules et leurs pauses — ex-Admin\VehicleController.
         *
         * ⚠️ Côté Blade, `Route::resource('vehicles')` n'exigeait que `view-vehicles`,
         * création, modification et suppression comprises. Ici, une permission par écriture.
         */
        Route::middleware('permission:view-vehicles')->group(function () {
            Route::get('/vehicles', [VehicleController::class, 'index'])->name('vehicles.index');
            Route::get('/vehicles/{vehicle}', [VehicleController::class, 'show'])->name('vehicles.show');
        });

        Route::post('/vehicles', [VehicleController::class, 'store'])
            ->middleware('permission:create-vehicles')->name('vehicles.store');

        Route::put('/vehicles/{vehicle}', [VehicleController::class, 'update'])
            ->middleware('permission:edit-vehicles')->name('vehicles.update');

        Route::delete('/vehicles/{vehicle}', [VehicleController::class, 'destroy'])
            ->middleware('permission:delete-vehicles')->name('vehicles.destroy');

        // ⚠️ Plus aucune écriture de l'état d'un véhicule (2026-10-21) : statut et pauses
        // véhicule découlent des pauses agent, du départ et de la reconduction. Les routes
        // `toggle-status`, `pauses`, `vehicle-pauses/{pause}/end` et leur annulation ont disparu.

        /*
         * Les contrats propriétaire-véhicule (F3).
         *
         * ⚠️ Le Blade gardait les sept routes par la seule `manage-contracts`. Elle se
         * découpe le 2026-09-26 en quatre permissions `*-contracts`, et seul
         * l'administrateur supprime.
         *
         * ⚠️ `defaults` est déclarée AVANT `/vehicle-contracts/{contract}` — même piège
         * que `owners/available-vehicles`. Toute permission qui fait saisir un contrat
         * l'ouvre : les écrans propriétaires comme ceux des contrats.
         */
        Route::get('/vehicle-contracts/defaults', [VehicleContractController::class, 'defaults'])
            ->middleware('permission:create-owners,edit-owners,create-contracts,edit-contracts')
            ->name('vehicle-contracts.defaults');

        Route::middleware('permission:view-contracts')->group(function () {
            Route::get('/vehicle-contracts', [VehicleContractController::class, 'index'])->name('vehicle-contracts.index');
            Route::get('/vehicle-contracts/{contract}', [VehicleContractController::class, 'show'])->name('vehicle-contracts.show');
        });

        Route::post('/vehicle-contracts', [VehicleContractController::class, 'store'])
            ->middleware('permission:create-contracts')->name('vehicle-contracts.store');

        Route::put('/vehicle-contracts/{contract}', [VehicleContractController::class, 'update'])
            ->middleware('permission:edit-contracts')->name('vehicle-contracts.update');

        // Le montant investi se corrige même avec un agent actif : affichage seul (2026-10-14).
        Route::patch('/vehicle-contracts/{contract}/invested-amount', [VehicleContractController::class, 'updateInvestedAmount'])
            ->middleware('permission:edit-contracts')->name('vehicle-contracts.invested-amount');

        // Les versements au propriétaire (2026-10-22) : le comptable, rôle Utilisateur.
        Route::get('/vehicle-contracts/{contract}/disbursements', [DisbursementController::class, 'index'])
            ->middleware('permission:view-disbursements')->name('vehicle-contracts.disbursements.index');
        Route::post('/vehicle-contracts/{contract}/disbursements', [DisbursementController::class, 'store'])
            ->middleware('permission:create-disbursements')->name('vehicle-contracts.disbursements.store');
        Route::get('/disbursements/contracts', [DisbursementController::class, 'contracts'])
            ->middleware('permission:create-disbursements')->name('disbursements.contracts');
        Route::get('/disbursements/{disbursement}/proof', [DisbursementController::class, 'proof'])
            ->middleware('permission:view-disbursements')->name('disbursements.proof');
        Route::patch('/disbursements/{disbursement}', [DisbursementController::class, 'update'])
            ->middleware('permission:edit-disbursements')->name('disbursements.update');
        Route::post('/disbursements/{disbursement}/cancel', [DisbursementController::class, 'cancel'])
            ->middleware('permission:edit-disbursements')->name('disbursements.cancel');

        // La préparation du véhicule (2026-10-20) : lecture de la preuve sous `view-contracts`,
        // tout le reste sous `edit-contracts`.
        Route::get('/vehicle-contracts/{contract}/preparation-steps/{step}/proof', [PreparationStepController::class, 'proof'])
            ->middleware('permission:view-contracts')->whereUuid(['contract', 'step'])->name('vehicle-contracts.preparation-steps.proof');
        Route::middleware('permission:edit-contracts')->prefix('/vehicle-contracts/{contract}/preparation-steps')
            ->name('vehicle-contracts.preparation-steps.')->group(function () {
                // Un identifiant mal formé est un 404, pas une erreur SQL en 500 (M-10).
                Route::post('/', [PreparationStepController::class, 'store'])->whereUuid('contract')->name('store');
                Route::patch('/{step}', [PreparationStepController::class, 'update'])->whereUuid(['contract', 'step'])->name('update');
                Route::delete('/{step}', [PreparationStepController::class, 'destroy'])->whereUuid(['contract', 'step'])->name('destroy');
                Route::post('/{step}/proof', [PreparationStepController::class, 'attachProof'])->whereUuid(['contract', 'step'])->name('proof.store');
                Route::delete('/{step}/proof', [PreparationStepController::class, 'removeProof'])->whereUuid(['contract', 'step'])->name('proof.destroy');
            });

        // Les affectations internes (2026-10-09) : un agent sur un véhicule, sans paiement.
        Route::middleware('permission:edit-contracts')->group(function () {
            Route::post('/vehicle-contracts/{contract}/internal-assignments', [InternalAssignmentController::class, 'store'])
                ->name('vehicle-contracts.internal-assignments.store');
            Route::get('/internal-assignments/available-drivers', [InternalAssignmentController::class, 'availableDrivers'])
                ->name('internal-assignments.available-drivers');
            Route::post('/internal-assignments/{assignment}/end', [InternalAssignmentController::class, 'end'])
                ->name('internal-assignments.end');
            // Solder aux deux cumuls atteints (2026-10-12).
            Route::post('/vehicle-contracts/{contract}/settle', [VehicleContractController::class, 'settle'])
                ->name('vehicle-contracts.settle');
        });

        Route::delete('/vehicle-contracts/{contract}', [VehicleContractController::class, 'destroy'])
            ->middleware('permission:delete-contracts')->name('vehicle-contracts.destroy');

        /*
         * Les communiqués (2026-10-13). Rédiger et suivre : `draft-announcements` ;
         * envoyer, relancer, retirer : `send-announcements`, à l'administrateur seul.
         *
         * ⚠️ Les deux chemins `recipients/*` sont déclarés AVANT `{announcement}`, et
         * `{announcement}` est contraint aux uuid : sans quoi « recipients » serait pris pour
         * un identifiant — et PostgreSQL refuserait de le comparer à une colonne uuid (500).
         */
        Route::middleware('permission:draft-announcements')->group(function () {
            Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
            Route::post('/announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
            Route::post('/announcements/recipients/preview', [AnnouncementController::class, 'preview'])->name('announcements.recipients.preview');
            Route::get('/announcements/recipients/search', [AnnouncementController::class, 'searchUsers'])->name('announcements.recipients.search');

            Route::get('/announcements/{announcement}', [AnnouncementController::class, 'show'])
                ->whereUuid('announcement')->name('announcements.show');
            Route::put('/announcements/{announcement}', [AnnouncementController::class, 'update'])
                ->whereUuid('announcement')->name('announcements.update');
            Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy'])
                ->whereUuid('announcement')->name('announcements.destroy');
            Route::post('/announcements/{announcement}/attachments', [AnnouncementController::class, 'addAttachment'])
                ->whereUuid('announcement')->name('announcements.attachments.store');
            Route::get('/announcements/{announcement}/attachments/{attachment}', [AnnouncementController::class, 'downloadAttachment'])
                ->whereUuid(['announcement', 'attachment'])->name('announcements.attachments.show');
            Route::delete('/announcements/{announcement}/attachments/{attachment}', [AnnouncementController::class, 'removeAttachment'])
                ->whereUuid(['announcement', 'attachment'])->name('announcements.attachments.destroy');
            Route::get('/announcements/{announcement}/recipients', [AnnouncementController::class, 'recipients'])
                ->whereUuid('announcement')->name('announcements.recipients');
            // Renvoyer comme un communiqué neuf (2026-11-04) : un brouillon, donc la rédaction.
            Route::post('/announcements/{announcement}/duplicate', [AnnouncementController::class, 'duplicate'])
                ->whereUuid('announcement')->name('announcements.duplicate');
        });

        Route::middleware('permission:send-announcements')->group(function () {
            Route::post('/announcements/{announcement}/send', [AnnouncementController::class, 'send'])
                ->whereUuid('announcement')->name('announcements.send');
            Route::post('/announcements/{announcement}/remind', [AnnouncementController::class, 'remind'])
                ->whereUuid('announcement')->name('announcements.remind');
            // Ajouter des destinataires à un communiqué envoyé (2026-11-04).
            Route::get('/announcements/{announcement}/recipients/new', [AnnouncementController::class, 'newRecipients'])
                ->whereUuid('announcement')->name('announcements.recipients.new');
            Route::post('/announcements/{announcement}/recipients', [AnnouncementController::class, 'addRecipients'])
                ->whereUuid('announcement')->name('announcements.recipients.store');
            Route::post('/announcements/{announcement}/withdraw', [AnnouncementController::class, 'withdraw'])
                ->whereUuid('announcement')->name('announcements.withdraw');
        });

        // Le journal d'activité (2026-09-29), en lecture seule, à l'administrateur seul.
        Route::get('/activity-log', [ActivityLogController::class, 'index'])
            ->middleware('permission:view-activity-log')
            ->name('activity-log.index');

        // Le glossaire des propriétaires (2026-10-30) : l'administrateur seul, comme les réglages.
        Route::middleware('permission:manage-business-settings')->prefix('glossary')->name('glossary.')->group(function () {
            Route::get('/', [GlossaryController::class, 'show'])->name('show');
            Route::post('/terms', [GlossaryController::class, 'store'])->name('terms.store');
            Route::patch('/terms/{term}', [GlossaryController::class, 'update'])->whereUuid('term')->name('terms.update');
            Route::delete('/terms/{term}', [GlossaryController::class, 'destroy'])->whereUuid('term')->name('terms.destroy');
        });

        /*
         * Les réglages (2026-09-29) : le prix des courses, et les durées et montants des
         * contrats véhicule. Une seule permission, à l'administrateur seul.
         */
        Route::middleware('permission:manage-business-settings')->prefix('settings')->name('settings.')->group(function () {
            Route::get('/pricing', [PricingSettingsController::class, 'show'])->name('pricing.show');
            Route::put('/pricing', [PricingSettingsController::class, 'update'])->name('pricing.update');
            Route::get('/vehicle-contracts', [VehicleContractSettingsController::class, 'show'])->name('vehicle-contracts.show');
            Route::put('/vehicle-contracts', [VehicleContractSettingsController::class, 'update'])->name('vehicle-contracts.update');
            // La liste par défaut des étapes de préparation (2026-10-20).
            Route::get('/preparation-steps', [PreparationStepSettingsController::class, 'show'])->name('preparation-steps.show');
            Route::put('/preparation-steps', [PreparationStepSettingsController::class, 'update'])->name('preparation-steps.update');
            // Les lieux populaires de la recherche de lieux (2026-10-27).
            Route::get('/popular-places', [PopularPlaceController::class, 'index'])->name('popular-places.index');
            Route::post('/popular-places', [PopularPlaceController::class, 'store'])->name('popular-places.store');
            Route::put('/popular-places/{place}', [PopularPlaceController::class, 'update'])->whereUuid('place')->name('popular-places.update');
            Route::delete('/popular-places/{place}', [PopularPlaceController::class, 'destroy'])->whereUuid('place')->name('popular-places.destroy');
        });

        /*
         * Les contrats agents (F4) — mêmes quatre permissions que les contrats véhicule.
         * Terminer un contrat est une modification : `edit-contracts`. Pas de création :
         * un contrat agent naît avec l'agent.
         *
         * ⚠️ `assignable-vehicles` est déclarée AVANT `/driver-contracts/{contract}`.
         */
        Route::get('/driver-contracts/assignable-vehicles', [DriverContractController::class, 'assignableVehicles'])
            ->middleware('permission:edit-contracts')->name('driver-contracts.assignable-vehicles');

        Route::middleware('permission:view-contracts')->group(function () {
            Route::get('/driver-contracts', [DriverContractController::class, 'index'])->name('driver-contracts.index');
            Route::get('/driver-contracts/{contract}', [DriverContractController::class, 'show'])->name('driver-contracts.show');
        });

        Route::middleware('permission:edit-contracts')->group(function () {
            Route::put('/driver-contracts/{contract}', [DriverContractController::class, 'update'])->name('driver-contracts.update');
            Route::post('/driver-contracts/{contract}/end', [DriverContractController::class, 'end'])->name('driver-contracts.end');
            // La date de début provisoire (2026-12-09).
            Route::post('/driver-contracts/{contract}/confirm-start', [DriverContractController::class, 'confirmStart'])->name('driver-contracts.confirm-start');
            Route::post('/driver-contracts/{contract}/postpone-start', [DriverContractController::class, 'postponeStart'])->name('driver-contracts.postpone-start');
        });

        // L'administrateur seul défait une fin de contrat saisie par erreur (2026-10-21).
        Route::post('/driver-contracts/{contract}/reopen', [DriverContractController::class, 'reopen'])
            ->middleware('permission:reopen-driver-contracts')->name('driver-contracts.reopen');

        Route::delete('/driver-contracts/{contract}', [DriverContractController::class, 'destroy'])
            ->middleware('permission:delete-contracts')->name('driver-contracts.destroy');

        /*
         * Les commissions (P1). Une commission s'ANNULE et ne s'efface plus (2026-09-26) ;
         * l'annulation porte `delete-commissions`, réservée à l'administrateur.
         */
        Route::middleware('permission:view-commissions')->group(function () {
            Route::get('/commissions', [CommissionController::class, 'index'])->name('commissions.index');
            Route::get('/commissions/{commission}', [CommissionController::class, 'show'])->name('commissions.show');
        });

        Route::post('/commissions/{commission}/cancel', [CommissionController::class, 'cancel'])
            ->middleware('permission:delete-commissions')->name('commissions.cancel');

        /*
         * Les paiements (P2). ⚠️ Le Blade n'exigeait AUCUNE permission sur la ressource, la
         * validation ni l'annulation. Depuis le 2026-09-26 : view / create / edit — qui
         * couvre la validation et l'annulation — / delete-payments, cette dernière réservée
         * à l'administrateur. On ne modifie, ne valide et ne supprime qu'un paiement en
         * attente ; un paiement validé s'annule.
         *
         * ⚠️ `payable-drivers` est déclarée AVANT `/payments/{payment}`.
         */
        Route::get('/payments/payable-drivers', [PaymentController::class, 'payableDrivers'])
            ->middleware('permission:create-payments')->name('payments.payable-drivers');
        Route::get('/payments/payable-drivers/{driver}/subscriptions', [PaymentController::class, 'payableDriverSubscriptions'])
            ->middleware('permission:create-payments')->name('payments.payable-driver-subscriptions');

        Route::middleware('permission:view-payments')->group(function () {
            Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
            Route::get('/payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
            // « Voir tous ses paiements » retirée le 2026-10-02 : la liste filtrée par agent la remplace.
        });

        Route::post('/payments', [PaymentController::class, 'store'])
            ->middleware('permission:create-payments')->name('payments.store');

        Route::middleware('permission:edit-payments')->group(function () {
            // Avant les routes paramétrées : « validate-batch » n'est pas un paiement.
            Route::post('/payments/validate-batch', [PaymentController::class, 'validateBatch'])->name('payments.validate-batch');
            Route::post('/payments/cancel-batch', [PaymentController::class, 'cancelBatch'])->name('payments.cancel-batch');
            Route::patch('/payments/{payment}/collected-on', [PaymentController::class, 'correctCollectionDate'])->name('payments.collected-on');
            Route::put('/payments/{payment}', [PaymentController::class, 'update'])->name('payments.update');
            Route::post('/payments/{payment}/validate', [PaymentController::class, 'validatePayment'])->name('payments.validate');
            Route::post('/payments/{payment}/cancel', [PaymentController::class, 'cancel'])->name('payments.cancel');
        });

        // Vider les paiements de contrat annulés (2026-10-01) — AVANT `/payments/{payment}`.
        Route::delete('/payments/cancelled', [PaymentController::class, 'purgeCancelled'])
            ->middleware('permission:purge-payments')->name('payments.purge-cancelled');

        Route::delete('/payments/{payment}', [PaymentController::class, 'destroy'])
            ->middleware('permission:delete-payments')->name('payments.destroy');

        /*
         * Générer les paiements d'une période (2026-10-01) — pour un contrat agent
         * EN COURS OU TERMINÉ : c'est ce qui permet de reconstituer les jours d'un agent parti.
         */
        Route::middleware('permission:create-payments')->group(function () {
            Route::post('/driver-contracts/{id}/payments/preview', [ContractPaymentGenerationController::class, 'preview'])->name('driver-contracts.payments.preview');
            Route::post('/driver-contracts/{id}/payments/generate', [ContractPaymentGenerationController::class, 'generate'])->name('driver-contracts.payments.generate');
        });

        /*
         * Les fiches de rémunération (2026-09-30). Relire et ajuster se délègue ;
         * valider, envoyer et annuler restent à l'administrateur.
         */
        Route::post('/remuneration-statements/generate', [RemunerationStatementController::class, 'generate'])
            ->middleware('permission:edit-remuneration-statements')->name('remuneration-statements.generate');

        Route::middleware('permission:view-remuneration-statements')->group(function () {
            Route::get('/remuneration-statements', [RemunerationStatementController::class, 'index'])->name('remuneration-statements.index');
            Route::get('/remuneration-statements/{id}', [RemunerationStatementController::class, 'show'])->name('remuneration-statements.show');
            Route::get('/remuneration-statements/{id}/pdf', [RemunerationStatementController::class, 'pdf'])->name('remuneration-statements.pdf');
        });

        // Vider les fiches annulées : une permission que seul l'administrateur porte (2026-10-01).
        Route::delete('/remuneration-statements/cancelled', [RemunerationStatementController::class, 'purgeCancelled'])
            ->middleware('permission:purge-remuneration-statements')->name('remuneration-statements.purge-cancelled');

        // Annuler : l'administrateur seul (2026-10-02), quand l'utilisateur valide et envoie.
        Route::post('/remuneration-statements/{id}/cancel', [RemunerationStatementController::class, 'cancel'])
            ->middleware('permission:cancel-remuneration-statements')->name('remuneration-statements.cancel');

        Route::patch('/remuneration-statements/{id}', [RemunerationStatementController::class, 'update'])
            ->middleware('permission:edit-remuneration-statements')->name('remuneration-statements.update');

        Route::middleware('permission:validate-remuneration-statements')->group(function () {
            Route::post('/remuneration-statements/{id}/validate', [RemunerationStatementController::class, 'validateStatement'])->name('remuneration-statements.validate');
            Route::post('/remuneration-statements/{id}/send', [RemunerationStatementController::class, 'send'])->name('remuneration-statements.send');
            Route::post('/remuneration-statements/{id}/pdf', [RemunerationStatementController::class, 'regeneratePdf'])->name('remuneration-statements.pdf.regenerate');
        });

        /*
         * Les réservations.
         *
         * ⚠️ `assignable-drivers` est déclarée AVANT `bookings/{booking}` : Laravel
         * confronte les routes dans l'ordre, et « bookings/assignable-drivers »
         * satisferait le paramètre `{booking}` si celui-ci venait en premier. On
         * chercherait alors une réservation dont l'identifiant est « assignable-drivers »
         * et l'écran recevrait un 404 sans cause visible.
         */
        Route::middleware('permission:view-bookings')->group(function () {
            Route::get('/bookings', [BookingController::class, 'index'])->name('bookings.index');
            Route::get('/bookings/assignable-drivers', [BookingController::class, 'assignableDrivers'])
                ->name('bookings.assignable-drivers');
            Route::get('/bookings/{booking}', [BookingController::class, 'show'])->name('bookings.show');
            Route::get('/bookings/{booking}/enrollment/id-document', [BookingEnrollmentController::class, 'idDocument'])
                ->name('bookings.enrollment.id-document');
            Route::get('/bookings/{booking}/quote-document', [BookingQuoteController::class, 'show'])
                ->name('bookings.quote-document.show');
        });

        // Le devis sert AUX DEUX formulaires, création et édition : n'importe laquelle
        // des deux permissions suffit à le demander.
        Route::post('/bookings/quote', [BookingController::class, 'quote'])
            ->middleware('permission:create-bookings,edit-bookings')
            ->name('bookings.quote');

        // Le PDF du devis (2026-12-28), à ne pas confondre avec `bookings/quote`, le calcul du prix.
        Route::post('/bookings/{booking}/quote-document', [BookingQuoteController::class, 'store'])
            ->middleware('permission:create-bookings,edit-bookings')->name('bookings.quote-document.store');

        Route::post('/bookings', [BookingController::class, 'store'])
            ->middleware('permission:create-bookings')->name('bookings.store');
        // Renouveler un abonnement achevé (2026-12-18) : une création, qui AFFECTE aussi l'agent
        // titulaire — d'où les deux permissions.
        Route::post('/bookings/{booking}/renew', [BookingController::class, 'renew'])
            ->middleware(['permission:create-bookings', 'permission:edit-bookings'])->name('bookings.renew');

        Route::middleware('permission:edit-bookings')->group(function () {
            Route::put('/bookings/{booking}', [BookingController::class, 'update'])
                ->name('bookings.update');
            // L'accord du client sur son devis (2026-12-28).
            Route::post('/bookings/{booking}/client-accepted', [BookingController::class, 'clientAccepted'])
                ->name('bookings.client-accepted');
            Route::post('/bookings/{booking}/assign-driver', [BookingController::class, 'assignDriver'])
                ->name('bookings.assign-driver');
            Route::post('/bookings/{booking}/remove-driver', [BookingController::class, 'removeDriver'])
                ->name('bookings.remove-driver');
            Route::post('/bookings/{booking}/status', [BookingController::class, 'changeStatus'])
                ->name('bookings.status');
            // ⚠️ À part de `status` : rouvrir DÉFAIT la commission, le gain de l'agent et
            // son compteur de trajets. Ce n'est pas un changement d'étiquette.
            Route::post('/bookings/{booking}/reopen', [BookingController::class, 'reopen'])
                ->name('bookings.reopen');
            // Les deux gestes d'abonnement du Blade de production (2026-09-25), reportés
            // le 2026-09-27. La résiliation ne concerne que les abonnements dont le
            // premier jour est fait : les autres passent par `status`.
            Route::post('/bookings/{booking}/transfer-subscription', [BookingController::class, 'transferSubscription'])
                ->name('bookings.transfer-subscription');
            Route::post('/bookings/{booking}/terminate-subscription', [BookingController::class, 'terminateSubscription'])
                ->name('bookings.terminate-subscription');
            // L'inscription d'un abonnement (2026-10-14).
            Route::put('/bookings/{booking}/enrollment', [BookingEnrollmentController::class, 'update'])
                ->name('bookings.enrollment.update');
            Route::post('/bookings/{booking}/enrollment/link', [BookingEnrollmentController::class, 'renewLink'])
                ->name('bookings.enrollment.link');
        });

        Route::delete('/bookings/{booking}', [BookingController::class, 'destroy'])
            ->middleware('permission:delete-bookings')->name('bookings.destroy');

        /*
         * Les pauses.
         *
         * ⚠️ Les routes prennent l'identifiant de l'AGENT (`drivers.id`), là où le Blade
         * emploie celui de son COMPTE (`users.id`). Les deux se ressemblent — ce sont
         * deux uuid — et se confondent sans rien casser de visible : les réponses
         * portent donc `id` et `user_id` explicitement.
         */
        Route::middleware('permission:view-leaves')->group(function () {
            Route::get('/leaves', [LeaveController::class, 'index'])->name('leaves.index');
            Route::get('/leaves/{driver}', [LeaveController::class, 'show'])->name('leaves.show');
        });

        Route::get('/leave-requests', [LeaveController::class, 'requests'])
            ->middleware('permission:view-leave-requests')
            ->name('leave-requests.index');

        /*
         * Les écritures sur les pauses.
         *
         * ⚠️ Six de ces huit routes n'ont AUCUNE garde de permission côté Blade — seulement
         * `profil:admin`. L'API est donc plus stricte, comme au sous-lot 3a. Le profil ne
         * suffit pas : il recouvre `admin` et `utilisateur`, et c'est la permission qui les
         * distingue.
         *
         * ⚠️ `edit-leaves` a été ajoutée au catalogue le 2026-09-22 : clôturer ou corriger
         * une pause n'est ni la créer ni la supprimer, et emprunter `create-leaves` aurait
         * dit autre chose. Rejouer le seeder de référence après déploiement.
         */
        Route::post('/leave-requests/{leave}/approve', [LeaveController::class, 'approve'])
            ->middleware('permission:approve-leave-requests')->name('leave-requests.approve');
        Route::post('/leave-requests/{leave}/reject', [LeaveController::class, 'reject'])
            ->middleware('permission:reject-leave-requests')->name('leave-requests.reject');

        Route::middleware('permission:create-leaves')->group(function () {
            Route::post('/drivers/{driver}/leaves/ongoing', [LeaveController::class, 'storeOngoing'])
                ->name('leaves.store-ongoing');
        });
        // Une pause PASSÉE, à l'administrateur seul (2026-11-23).
        Route::middleware('permission:create-historical-leaves')->group(function () {
            Route::post('/drivers/{driver}/leaves/historical', [LeaveController::class, 'storeHistorical'])
                ->name('leaves.store-historical');
        });

        Route::middleware('permission:edit-leaves')->group(function () {
            Route::patch('/leaves/{leave}/end', [LeaveController::class, 'end'])->name('leaves.end');
            Route::patch('/leaves/{leave}/historical', [LeaveController::class, 'updateHistorical'])
                ->name('leaves.update-historical');
            Route::patch('/leaves/{leave}/ongoing', [LeaveController::class, 'updateOngoing'])
                ->name('leaves.update-ongoing');
        });

        Route::delete('/leaves/{leave}', [LeaveController::class, 'destroy'])
            ->middleware('permission:delete-leaves')->name('leaves.destroy');

        /*
         * Les comptes administrateurs — ex-Admin\UserController (U1, 2026-09-26).
         *
         * ⚠️ Côté Blade, `Route::resource('users')` n'exigeait que `view-users`, écritures
         * comprises — et le rôle `utilisateur` porte `view-users` : il pouvait créer un
         * compte `admin`. Ici, une permission par écriture.
         *
         * Le mot de passe initial se génère côté front (`utils/password.ts`), comme pour
         * les agents et les propriétaires : pas de route dédiée.
         */
        Route::get('/users', [UserController::class, 'index'])
            ->middleware('permission:view-users')->name('users.index');
        Route::post('/users', [UserController::class, 'store'])
            ->middleware('permission:create-users')->name('users.store');

        Route::middleware('permission:edit-users')->group(function () {
            Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
            Route::post('/users/{user}/status', [UserController::class, 'setStatus'])->name('users.status');
            Route::post('/users/{user}/password', [UserController::class, 'updatePassword'])
                ->name('users.password');
        });

        Route::delete('/users/{user}', [UserController::class, 'destroy'])
            ->middleware('permission:delete-users')->name('users.destroy');

        /*
         * Les rôles et le catalogue des permissions — ex-Admin\RoleController et
         * Admin\PermissionController (U2, 2026-09-26).
         *
         * ⚠️ Les cinq rôles de référence sont en lecture seule (`ROLE_REFERENCE_LOCKED`) :
         * le seeder, rejoué au déploiement, effacerait ce qu'on y changerait. Le catalogue
         * des permissions se lit et ne s'écrit plus ; il sert aussi la modale d'un rôle,
         * d'où la permission alternative.
         */
        Route::get('/permissions', [RoleController::class, 'permissions'])
            ->middleware('permission:view-permissions,create-roles,edit-roles')->name('permissions.index');
        Route::middleware('permission:view-roles')->group(function () {
            Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
            Route::get('/roles/{role}', [RoleController::class, 'show'])->name('roles.show');
        });
        Route::post('/roles', [RoleController::class, 'store'])
            ->middleware('permission:create-roles')->name('roles.store');
        Route::put('/roles/{role}', [RoleController::class, 'update'])
            ->middleware('permission:edit-roles')->name('roles.update');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])
            ->middleware('permission:delete-roles')->name('roles.destroy');
    });
