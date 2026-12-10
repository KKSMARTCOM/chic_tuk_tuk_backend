<?php

namespace App\Domains\Workforce\Application\Data;

use App\Domains\Workforce\Domain\Rules\DriverContractRules;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Shared\Data\BaseData;

/** Le cadre « Contrat véhicule actif » du dossier agent — null si l'agent n'a aucun contrat actif. */
final class AdminDriverActiveContractData extends BaseData
{
    public function __construct(
        // L'identifiant du CONTRAT agent — pour « Modifier » et « Terminer » (F4).
        public string $id,
        public string $vehicleId,
        public string $vehicleNumber,
        public ?string $vehicleType,
        public ?string $vehicleColor,
        public ?string $ownerId,
        public ?string $ownerName,
        public ?string $ownerPhone,
        public int $contractMonths,
        public string $startDate,
        public int $monthsElapsed,
        /** Le contrat reste modifiable tant qu'aucune pause ni paiement n'y est lié. */
        public bool $editable,
        /** Début prévu, pas encore confirmé : ni paiement, ni fin, en attendant « Début effectif ». */
        public bool $isProvisional,
    ) {}

    public static function fromModel(DriverContract $contract, Vehicle $vehicle): self
    {
        return new self(
            id: $contract->id,
            vehicleId: $vehicle->id,
            vehicleNumber: $vehicle->vehicle_number,
            vehicleType: $vehicle->vehicle_type,
            vehicleColor: $vehicle->color,
            ownerId: $vehicle->owner_id,
            ownerName: $vehicle->owner?->name,
            ownerPhone: $vehicle->owner?->phone,
            contractMonths: (int) $contract->contract_months,
            startDate: $contract->start_date->format('Y-m-d'),
            monthsElapsed: (int) $contract->months_elapsed,
            editable: ! DriverContractRules::hasHistory($contract),
            isProvisional: $contract->isProvisional(),
        );
    }
}
