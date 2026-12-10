<?php

namespace App\Domains\Workforce\Application\Actions;

use App\Domains\Finance\Domain\Rules\ContractTargets;
use App\Domains\Fleet\Application\Actions\EndVehiclePauseBeforeAgentStart;
use App\Domains\Fleet\Application\Actions\TakeOverVehicle;
use App\Domains\Workforce\Domain\VehicleAssignmentRules;
use App\Models\Driver;
use App\Models\DriverContract;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;

/**
 * Renouvelle le contrat d'un agent — ex-`DriverService::createRenewalContract()`, déplacé
 * sans changement le 2026-09-27 : la création et la modification d'un agent le partagent.
 */
final class CreateRenewalContract
{
    public function __construct(
        private readonly CreateProvisionalDriverContract $createProvisional,
        private readonly SyncDriverAvailability $syncAvailability,
    ) {}

    public function __invoke(Driver $driver, array $data): void
    {
        $vehicle = Vehicle::findOrFail($data['renewal_vehicle_id']);

        // Vérifier que le véhicule appartient au propriétaire sélectionné
        if ($vehicle->owner_id !== $data['renewal_owner_id']) {
            throw new \Exception('Ce véhicule n\'appartient pas au propriétaire sélectionné.');
        }

        // Un renouvellement suppose un contrat qui a déjà roulé : jamais un contrat en
        // attente (2026-10-09).
        // Verrou du contrat propriétaire AVANT les vérifications : deux reconductions, ou une
        // reconduction et une réouverture, ne prennent pas le même véhicule en même temps.
        $vehicleContract = $vehicle->activeVehicleContract
            ? VehicleContract::query()->lockForUpdate()->find($vehicle->activeVehicleContract->id)
            : null;

        if (! $vehicleContract) {
            throw new \Exception('Le véhicule sélectionné n\'a pas de contrat actif.');
        }

        // Les mois TRAVAILLÉS du contrat propriétaire (2026-10-12) : une immobilisation ne
        // raccourcit plus le contrat de l'agent suivant. Durée restante nulle sur un contrat
        // actif : le véhicule roule jusqu'aux cumuls, d'au moins 1 mois.
        $remainingMonths = ContractTargets::remainingMonths($vehicleContract);
        $minimum = max(1, $remainingMonths);

        $requestedMonths = (int) $data['renewal_contract_months'];
        if ($requestedMonths < $minimum) {
            throw new \Exception($remainingMonths > 0
                ? "La durée demandée ({$requestedMonths} mois) est inférieure au temps restant ({$remainingMonths} mois) sur ce contrat."
                : "La durée demandée ({$requestedMonths} mois) est inférieure à 1 mois.");
        }

        // Validation règles métier (1 véhicule = 1 agent)
        VehicleAssignmentRules::assertAssignable($vehicle);
        VehicleAssignmentRules::assertAccountOpen($driver);

        // Date de début PROVISOIRE (2026-12-09) : la pause « changement d'agent » reste ouverte, et
        // le véhicule hors service, jusqu'au début effectif.
        ($this->createProvisional)($driver, $vehicle, $vehicleContract, $data['renewal_start_date'], $requestedMonths);

        ($this->syncAvailability)($driver);
    }
}
