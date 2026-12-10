<?php

namespace App\Domains\Fleet\Application\Notifications;

use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehicleContractPreparationStep;
use App\Domains\Fleet\Domain\Models\VehiclePause;
use App\Domains\Notification\Application\NotificationChannel;
use App\Domains\Workforce\Domain\Models\DriverContract;
use Carbon\CarbonInterface;

/**
 * Qui est prévenu de quoi pour les véhicules (2026-12) : pauses, immobilisation, préparation,
 * mise en service, fin du contrat. Sorties mot pour mot du `Notifier` ; l'envoi passe par
 * `NotificationChannel`.
 *
 * | Événement                              | Destinataire                |
 * |----------------------------------------|-----------------------------|
 * | Véhicule mis en pause / reprise        | le propriétaire du véhicule |
 * | Véhicule immobilisé (départ de l'agent) | le propriétaire du véhicule |
 * | Reprise après l'annulation d'un départ | le propriétaire du véhicule |
 * | Étape de préparation faite             | le propriétaire du véhicule |
 * | Véhicule en service, contrat soldé     | le propriétaire du véhicule |
 * | Arrivée d'un agent prévue / reportée / annulée | le propriétaire, sans le nom de l'agent |
 *
 * ⚠️ Mêmes règles : APRÈS la transaction, jamais d'échec bruyant (le canal s'en charge).
 */
final class FleetNotifications
{
    public function __construct(private readonly NotificationChannel $channel) {}

    // ----- Pauses véhicule ---------------------------------------------------

    /**
     * Un véhicule est mis en pause : son PROPRIÉTAIRE est prévenu, avec le motif.
     *
     * Le motif est le cœur du message : un propriétaire qui voit son véhicule à l'arrêt
     * sans savoir pourquoi appelle l'administration, et c'est précisément cet appel que
     * la notification remplace.
     */
    public function vehiclePaused(VehiclePause $pause): void
    {
        $vehicule = $pause->vehicle;

        $this->channel->vers(
            $vehicule?->owner,
            'Véhicule en pause',
            $this->channel->immatriculation($vehicule).' est en pause depuis le '.$this->channel->jour($pause->start_date)
                .' — motif : '.$pause->reason_label
                .($pause->reason_notes ? " ({$pause->reason_notes})" : ''),
            'warning',
            $vehicule ? "/owner/vehicles/{$vehicule->id}/pauses" : null,
        );
    }

    /**
     * L'agent est parti (2026-11-03) : le véhicule n'est pas « en pause », il est IMMOBILISÉ en
     * attente d'un nouvel agent. Son PROPRIÉTAIRE est prévenu, sans le motif du départ, qui
     * regarde l'agent.
     */
    public function vehicleImmobilized(VehiclePause $pause): void
    {
        $vehicule = $pause->vehicle;

        $this->channel->vers(
            $vehicule?->owner,
            'Véhicule immobilisé',
            $this->channel->immatriculation($vehicule).' est immobilisé depuis le '.$this->channel->jour($pause->start_date)
                .', en attente d\'un nouvel agent.',
            'warning',
            $vehicule ? "/owner/vehicles/{$vehicule->id}/pauses" : null,
        );
    }

    /**
     * Le départ d'un agent était une erreur, l'administrateur l'a annulé (2026-10-21) : le
     * véhicule, que le propriétaire voyait immobilisé, est de nouveau en service.
     */
    public function vehicleBackAfterReopen(Vehicle $vehicle): void
    {
        $this->channel->vers(
            $vehicle->owner,
            'Reprise du véhicule',
            $this->channel->immatriculation($vehicle).' est de nouveau en service : le départ de son agent a été annulé.',
            'success',
            "/owner/vehicles/{$vehicle->id}",
        );
    }

    public function vehiclePauseEnded(VehiclePause $pause): void
    {
        $vehicule = $pause->vehicle;

        $this->channel->vers(
            $vehicule?->owner,
            'Reprise du véhicule',
            $this->channel->immatriculation($vehicule).' a repris du service le '.$this->channel->jour($pause->end_date).'.',
            'success',
            $vehicule ? "/owner/vehicles/{$vehicule->id}/pauses" : null,
        );
    }

    // ----- Contrats propriétaires --------------------------------------------

    /** Une étape de préparation cochée : le propriétaire suit son véhicule (2026-10-20). */
    public function preparationStepDone(VehicleContractPreparationStep $step): void
    {
        $vehicle = $step->vehicleContract?->vehicle;
        // « Installation… » devient « installation… », mais un sigle garde sa capitale : « GPS… » (M-8).
        $second = mb_substr($step->label, 1, 1);
        $label = $second !== '' && $second === mb_strtoupper($second) && $second !== mb_strtolower($second)
            ? $step->label
            : mb_strtolower(mb_substr($step->label, 0, 1)).mb_substr($step->label, 1);

        $this->channel->vers(
            $vehicle?->owner,
            'Préparation de votre véhicule',
            ($vehicle?->vehicle_number ?? '').' : '.$label.', faite le '.$step->done_on?->format('d/m/Y').'.',
            'info',
            $vehicle ? "/owner/vehicles/{$vehicle->id}" : null,
        );
    }

    /** Le contrat en attente a commencé : le véhicule roule pour son propriétaire (2026-10-09). */
    public function vehicleInService(VehicleContract $contract): void
    {
        $vehicle = $contract->vehicle;

        $this->channel->vers(
            $vehicle?->owner,
            'Véhicule en service',
            'Votre véhicule '.($vehicle?->vehicle_number ?? '').' est en service depuis le '.$contract->start_date->format('d/m/Y').'.',
            'success',
            $vehicle ? "/owner/vehicles/{$vehicle->id}" : null,
        );
    }

    // ----- Arrivée d'un agent au début provisoire (2026-12-09) -----------------
    // Le propriétaire ne voit jamais le nom de l'agent.

    /** Un agent est prévu sur le véhicule, à une date de début provisoire. */
    public function agentArrivalPlanned(DriverContract $contract): void
    {
        $vehicle = $contract->vehicle;

        $this->channel->vers(
            $vehicle?->owner,
            'Arrivée de votre agent',
            'Votre véhicule '.($vehicle?->vehicle_number ?? '').' : arrivée de l\'agent prévue le '.$this->channel->jour($contract->start_date).'.',
            'info',
            $vehicle ? "/owner/vehicles/{$vehicle->id}" : null,
        );
    }

    /** La date de début prévue change. */
    public function agentArrivalPostponed(DriverContract $contract): void
    {
        $vehicle = $contract->vehicle;

        $this->channel->vers(
            $vehicle?->owner,
            'Arrivée de votre agent reportée',
            'Votre véhicule '.($vehicle?->vehicle_number ?? '').' : arrivée de l\'agent reportée au '.$this->channel->jour($contract->start_date).'.',
            'info',
            $vehicle ? "/owner/vehicles/{$vehicle->id}" : null,
        );
    }

    /** Le contrat provisoire est supprimé : l'agent ne vient pas. */
    public function agentArrivalCancelled(Vehicle $vehicle, CarbonInterface $plannedOn): void
    {
        $this->channel->vers(
            $vehicle->owner,
            'Arrivée de votre agent annulée',
            'Votre véhicule '.$vehicle->vehicle_number.' : l\'arrivée de l\'agent prévue le '.$this->channel->jour($plannedOn).' est annulée.',
            'info',
            "/owner/vehicles/{$vehicle->id}",
        );
    }

    /** Le contrat soldé par l'admin (2026-10-12). */
    public function vehicleContractSettled(VehicleContract $contract): void
    {
        $vehicle = $contract->vehicle;

        $this->channel->vers(
            $vehicle?->owner,
            'Contrat terminé',
            'Le contrat de votre véhicule '.($vehicle?->vehicle_number ?? '').' a pris fin le '.$contract->end_date->format('d/m/Y').'.',
            'success',
            $vehicle ? "/owner/vehicles/{$vehicle->id}" : null,
        );
    }
}
