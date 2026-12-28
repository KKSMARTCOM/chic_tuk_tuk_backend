<?php

namespace App\Domains\Audit\Domain\Enums;

/**
 * Le catalogue des événements du journal d'activité.
 *
 * Le code (`booking.driver_assigned`) est ce qui se filtre et se stocke ; le libellé est
 * celui du filtre de l'écran. Un événement ajouté ici l'est aussi dans le `{Domaine}Journal`
 * de son domaine, qui en écrit la phrase.
 */
enum ActivityEvent: string
{
    // Connexions et comptes
    case Login = 'auth.login';
    case LoginFailed = 'auth.login_failed';
    case Logout = 'auth.logout';
    case SessionRevoked = 'auth.session_revoked';
    case OtherSessionsRevoked = 'auth.other_sessions_revoked';
    case PasswordChanged = 'auth.password_changed';
    case PasswordReset = 'auth.password_reset';

    // Réservations
    case BookingCreated = 'booking.created';
    case BookingEnrollmentSubmitted = 'booking.enrollment_submitted';
    case BookingEnrollmentCorrected = 'booking.enrollment_corrected';
    case BookingEnrollmentLinkRenewed = 'booking.enrollment_link_renewed';
    case BookingEnrollmentIdDocumentPurged = 'booking.enrollment_id_document_purged';
    case BookingUpdated = 'booking.updated';
    case BookingDeleted = 'booking.deleted';
    case BookingDriverAssigned = 'booking.driver_assigned';
    case BookingDriverRemoved = 'booking.driver_removed';
    case BookingStatusChanged = 'booking.status_changed';
    case BookingReopened = 'booking.reopened';
    case BookingAccepted = 'booking.accepted';
    case BookingStarted = 'booking.started';
    case BookingCompleted = 'booking.completed';
    case BookingCancelled = 'booking.cancelled';
    case BookingExpired = 'booking.expired';
    case SubscriptionRevoked = 'booking.subscription_revoked';
    case SubscriptionTransferred = 'booking.subscription_transferred';
    case SubscriptionTerminated = 'booking.subscription_terminated';
    case SubscriptionRenewed = 'booking.renewed';
    case BookingClientAccepted = 'booking.client_accepted';
    case BookingQuoteGenerated = 'booking.quote_generated';
    case BookingQuotesPurged = 'booking.quotes_purged';

    // Comptes (propriétaires, agents, administrateurs) et rôles
    case AccountCreated = 'account.created';
    case AccountUpdated = 'account.updated';
    case AccountStatusChanged = 'account.status_changed';
    case AccountPasswordSet = 'account.password_set';
    case AccountDeleted = 'account.deleted';
    case RoleCreated = 'account.role_created';
    case RoleUpdated = 'account.role_updated';
    case RoleDeleted = 'account.role_deleted';

    // Agents : disponibilité et contrats
    case DriverAvailabilityChanged = 'driver.availability_changed';
    case DriverContractUpdated = 'driver.contract_updated';
    case DriverContractEnded = 'driver.contract_ended';
    case DriverContractDeleted = 'driver.contract_deleted';
    case DriverContractReopened = 'driver.contract_reopened';
    case DriverContractStartConfirmed = 'driver.contract_start_confirmed';
    case DriverContractStartPostponed = 'driver.contract_start_postponed';

    // Pauses des agents
    case LeaveRequested = 'leave.requested';
    case LeaveApproved = 'leave.approved';
    case LeaveRejected = 'leave.rejected';
    case LeaveEnded = 'leave.ended';
    case LeaveAdded = 'leave.added';
    case LeaveCorrected = 'leave.corrected';
    case LeaveDeleted = 'leave.deleted';
    case LeavesStarted = 'leave.started';

    // Flotte : véhicules, pauses véhicule, contrats véhicule
    case VehicleCreated = 'vehicle.created';
    case VehicleUpdated = 'vehicle.updated';
    case VehicleStatusChanged = 'vehicle.status_changed';
    case VehicleDeleted = 'vehicle.deleted';
    case VehiclePaused = 'vehicle.paused';
    case VehiclePauseEnded = 'vehicle.pause_ended';
    case VehiclePauseCancelled = 'vehicle.pause_cancelled';
    case VehicleContractCreated = 'vehicle.contract_created';
    case VehicleContractUpdated = 'vehicle.contract_updated';
    case VehicleContractInvestedAmountUpdated = 'vehicle.contract_invested_amount_updated';
    case VehicleContractDeleted = 'vehicle.contract_deleted';
    case VehicleContractActivated = 'vehicle.contract_activated';
    case VehicleContractTargetReached = 'vehicle.contract_target_reached';
    case VehicleContractCompleted = 'vehicle.contract_completed';
    case InternalAssignmentCreated = 'vehicle.internal_assignment_created';
    case InternalAssignmentEnded = 'vehicle.internal_assignment_ended';
    case PreparationStepDone = 'vehicle.preparation_step_done';
    case PreparationStepUndone = 'vehicle.preparation_step_undone';
    case PreparationStepRedated = 'vehicle.preparation_step_redated';
    case PreparationStepAdded = 'vehicle.preparation_step_added';
    case PreparationStepRenamed = 'vehicle.preparation_step_renamed';
    case PreparationStepRemoved = 'vehicle.preparation_step_removed';
    case PreparationProofAttached = 'vehicle.preparation_proof_attached';
    case PreparationProofRemoved = 'vehicle.preparation_proof_removed';

    // Paiements et commissions
    case PaymentCreated = 'payment.created';
    case PaymentUpdated = 'payment.updated';
    case PaymentValidated = 'payment.validated';
    case PaymentCancelled = 'payment.cancelled';
    case PaymentDeleted = 'payment.deleted';
    case DisbursementRecorded = 'payment.disbursement_recorded';
    case DisbursementUpdated = 'payment.disbursement_updated';
    case DisbursementCancelled = 'payment.disbursement_cancelled';
    case DailyPaymentsGenerated = 'payment.daily_generated';
    case ContractPaymentsGenerated = 'payment.period_generated';
    case PaymentsBatchValidated = 'payment.batch_validated';
    case PaymentsBatchCancelled = 'payment.batch_cancelled';
    case CancelledPaymentsPurged = 'payment.cancelled_purged';
    case CommissionCancelled = 'payment.commission_cancelled';

    // Fiches de rémunération des propriétaires
    case RemunerationStatementsGenerated = 'remuneration_statement.generated';
    case RemunerationStatementValidated = 'remuneration_statement.validated';
    case RemunerationStatementSent = 'remuneration_statement.sent';
    case RemunerationStatementSendRequested = 'remuneration_statement.send_requested';
    case RemunerationStatementCancelled = 'remuneration_statement.cancelled';
    case RemunerationStatementsPurged = 'remuneration_statement.purged';

    // Communiqués (2026-10-13)
    case AnnouncementSent = 'announcement.sent';
    case AnnouncementReminded = 'announcement.reminded';
    case AnnouncementRecipientsAdded = 'announcement.recipients_added';
    case AnnouncementDuplicated = 'announcement.duplicated';
    case AnnouncementWithdrawn = 'announcement.withdrawn';
    case AnnouncementDeleted = 'announcement.deleted';

    // Réglages
    case PricingUpdated = 'settings.pricing_updated';
    case ContractTermsUpdated = 'settings.contract_terms_updated';
    case PreparationStepsUpdated = 'settings.preparation_steps_updated';
    case GlossaryTermCreated = 'settings.glossary_term_created';
    case GlossaryTermUpdated = 'settings.glossary_term_updated';
    case GlossaryTermShown = 'settings.glossary_term_shown';
    case GlossaryTermHidden = 'settings.glossary_term_hidden';
    case GlossaryTermDeleted = 'settings.glossary_term_deleted';
    // La FAQ, remplacée par le glossaire le 2026-10-30 : ces codes ne nomment plus que l'historique.
    case FaqSectionCreated = 'settings.faq_section_created';
    case FaqSectionRenamed = 'settings.faq_section_renamed';
    case FaqSectionMoved = 'settings.faq_section_moved';
    case FaqSectionDeleted = 'settings.faq_section_deleted';
    case FaqEntryCreated = 'settings.faq_entry_created';
    case FaqEntryUpdated = 'settings.faq_entry_updated';
    case FaqEntryShown = 'settings.faq_entry_shown';
    case FaqEntryHidden = 'settings.faq_entry_hidden';
    case FaqEntryMoved = 'settings.faq_entry_moved';
    case FaqEntryDeleted = 'settings.faq_entry_deleted';
    case PopularPlaceAdded = 'settings.popular_place_added';
    case PopularPlaceUpdated = 'settings.popular_place_updated';
    case PopularPlaceRemoved = 'settings.popular_place_removed';

    public function label(): string
    {
        return match ($this) {
            self::Login => 'Connexion',
            self::LoginFailed => 'Connexion refusée',
            self::Logout => 'Déconnexion',
            self::SessionRevoked => 'Appareil déconnecté',
            self::OtherSessionsRevoked => 'Autres appareils déconnectés',
            self::PasswordChanged => 'Mot de passe changé',
            self::PasswordReset => 'Mot de passe réinitialisé',
            self::BookingCreated => 'Réservation créée',
            self::BookingEnrollmentSubmitted => 'Inscription d\'abonnement reçue',
            self::BookingEnrollmentCorrected => 'Inscription d\'abonnement corrigée',
            self::BookingEnrollmentLinkRenewed => 'Lien d\'inscription renouvelé',
            self::BookingEnrollmentIdDocumentPurged => 'Pièces d\'identité effacées',
            self::BookingUpdated => 'Réservation modifiée',
            self::BookingDeleted => 'Réservation supprimée',
            self::BookingDriverAssigned => 'Agent affecté',
            self::BookingDriverRemoved => 'Agent retiré',
            self::BookingStatusChanged => 'Statut changé',
            self::BookingReopened => 'Course rouverte',
            self::BookingAccepted => 'Course acceptée',
            self::BookingStarted => 'Course démarrée',
            self::BookingCompleted => 'Course terminée',
            self::BookingCancelled => 'Course annulée',
            self::BookingExpired => 'Réservation expirée',
            self::SubscriptionRevoked => 'Abonnement rendu',
            self::SubscriptionTransferred => 'Abonnement transféré',
            self::SubscriptionTerminated => 'Abonnement résilié',
            self::SubscriptionRenewed => 'Abonnement renouvelé',
            self::BookingClientAccepted => 'Accord du client',
            self::BookingQuoteGenerated => 'Devis généré',
            self::BookingQuotesPurged => 'Devis effacés',
            self::AccountCreated => 'Compte créé',
            self::AccountUpdated => 'Compte modifié',
            self::AccountStatusChanged => 'Compte activé ou désactivé',
            self::AccountPasswordSet => 'Mot de passe défini par un admin',
            self::AccountDeleted => 'Compte supprimé',
            self::RoleCreated => 'Rôle créé',
            self::RoleUpdated => 'Rôle modifié',
            self::RoleDeleted => 'Rôle supprimé',
            self::DriverAvailabilityChanged => 'Disponibilité d\'un agent',
            self::DriverContractUpdated => 'Contrat agent modifié',
            self::DriverContractEnded => 'Contrat agent terminé',
            self::DriverContractDeleted => 'Contrat agent supprimé',
            self::DriverContractReopened => 'Fin de contrat agent annulée',
            self::DriverContractStartConfirmed => 'Début effectif d\'un contrat agent',
            self::DriverContractStartPostponed => 'Début prévu d\'un contrat agent reporté',
            self::LeaveRequested => 'Pause demandée',
            self::LeaveApproved => 'Pause validée',
            self::LeaveRejected => 'Pause refusée',
            self::LeaveEnded => 'Pause terminée',
            self::LeaveAdded => 'Pause saisie par un admin',
            self::LeaveCorrected => 'Pause corrigée',
            self::LeaveDeleted => 'Pause supprimée',
            self::LeavesStarted => 'Pauses démarrées',
            self::VehicleCreated => 'Véhicule ajouté',
            self::VehicleUpdated => 'Véhicule modifié',
            self::VehicleStatusChanged => 'Véhicule activé ou désactivé',
            self::VehicleDeleted => 'Véhicule supprimé',
            self::VehiclePaused => 'Véhicule mis en pause',
            self::VehiclePauseEnded => 'Pause véhicule terminée',
            self::VehiclePauseCancelled => 'Pause véhicule annulée',
            self::VehicleContractCreated => 'Contrat propriétaire créé',
            self::VehicleContractUpdated => 'Contrat propriétaire modifié',
            self::VehicleContractInvestedAmountUpdated => 'Montant investi corrigé',
            self::VehicleContractDeleted => 'Contrat propriétaire supprimé',
            self::VehicleContractActivated => 'Contrat propriétaire commencé',
            self::VehicleContractTargetReached => 'Cumul du contrat atteint',
            self::VehicleContractCompleted => 'Contrat propriétaire soldé',
            self::InternalAssignmentCreated => 'Agent interne affecté',
            self::InternalAssignmentEnded => 'Affectation interne terminée',
            self::PreparationStepDone => 'Étape de préparation cochée',
            self::PreparationStepUndone => 'Étape de préparation décochée',
            self::PreparationStepRedated => 'Étape de préparation datée de nouveau',
            self::PreparationStepAdded => 'Étape de préparation ajoutée',
            self::PreparationStepRenamed => 'Étape de préparation renommée',
            self::PreparationStepRemoved => 'Étape de préparation retirée',
            self::PreparationProofAttached => 'Preuve d\'étape jointe',
            self::PreparationProofRemoved => 'Preuve d\'étape retirée',
            self::PaymentCreated => 'Paiement enregistré',
            self::PaymentUpdated => 'Paiement modifié',
            self::PaymentValidated => 'Paiement validé',
            self::PaymentCancelled => 'Paiement annulé',
            self::PaymentDeleted => 'Paiement supprimé',
            self::DisbursementRecorded => 'Versement enregistré',
            self::DisbursementUpdated => 'Versement corrigé',
            self::DisbursementCancelled => 'Versement annulé',
            self::DailyPaymentsGenerated => 'Paiements journaliers générés',
            self::ContractPaymentsGenerated => 'Paiements générés sur une période',
            self::PaymentsBatchValidated => 'Paiements validés en groupe',
            self::PaymentsBatchCancelled => 'Paiements annulés en groupe',
            self::CancelledPaymentsPurged => 'Paiements annulés vidés',
            self::CommissionCancelled => 'Commission annulée',
            self::RemunerationStatementsGenerated => 'Fiches de rémunération générées',
            self::RemunerationStatementValidated => 'Fiche de rémunération validée',
            self::RemunerationStatementSent => 'Fiche de rémunération envoyée',
            self::RemunerationStatementSendRequested => 'Envoi d\'une fiche de rémunération demandé',
            self::RemunerationStatementCancelled => 'Fiche de rémunération annulée',
            self::RemunerationStatementsPurged => 'Fiches annulées vidées',
            self::AnnouncementSent => 'Communiqué envoyé',
            self::AnnouncementReminded => 'Communiqué relancé',
            self::AnnouncementRecipientsAdded => 'Destinataires ajoutés',
            self::AnnouncementDuplicated => 'Communiqué dupliqué',
            self::AnnouncementWithdrawn => 'Communiqué retiré',
            self::AnnouncementDeleted => 'Brouillon de communiqué supprimé',
            self::PricingUpdated => 'Tarifs modifiés',
            self::ContractTermsUpdated => 'Réglages des contrats modifiés',
            self::PreparationStepsUpdated => 'Étapes de préparation modifiées',
            self::GlossaryTermCreated => 'Terme du glossaire ajouté',
            self::GlossaryTermUpdated => 'Terme du glossaire modifié',
            self::GlossaryTermShown => 'Terme du glossaire montré',
            self::GlossaryTermHidden => 'Terme du glossaire masqué',
            self::GlossaryTermDeleted => 'Terme du glossaire supprimé',
            self::FaqSectionCreated => 'Rubrique de FAQ ajoutée',
            self::FaqSectionRenamed => 'Rubrique de FAQ renommée',
            self::FaqSectionMoved => 'Rubrique de FAQ déplacée',
            self::FaqSectionDeleted => 'Rubrique de FAQ supprimée',
            self::FaqEntryCreated => 'Question de FAQ ajoutée',
            self::FaqEntryUpdated => 'Question de FAQ modifiée',
            self::FaqEntryShown => 'Question de FAQ montrée',
            self::FaqEntryHidden => 'Question de FAQ masquée',
            self::FaqEntryMoved => 'Question de FAQ déplacée',
            self::FaqEntryDeleted => 'Question de FAQ supprimée',
            self::PopularPlaceAdded => 'Lieu populaire ajouté',
            self::PopularPlaceUpdated => 'Lieu populaire modifié',
            self::PopularPlaceRemoved => 'Lieu populaire supprimé',
        };
    }

    /**
     * Le groupe du filtre de l'écran.
     *
     * ⚠️ Un groupe = un PRÉFIXE de code : l'écran filtre un groupe entier par `booking.`,
     * `vehicle.`… C'est pourquoi les contrats véhicule sont `vehicle.contract_*` et les
     * commissions `payment.commission_*` : un préfixe à part les sortirait de leur groupe.
     */
    public function group(): string
    {
        return match (strtok($this->value, '.')) {
            'auth' => 'Connexions',
            'account' => 'Comptes et rôles',
            'driver' => 'Agents',
            'leave' => 'Pauses',
            'booking' => 'Réservations',
            'vehicle' => 'Flotte',
            'payment' => 'Paiements',
            'remuneration_statement' => 'Fiches de rémunération',
            'announcement' => 'Communiqués',
            default => 'Réglages',
        };
    }
}
