<?php

namespace App\Domains\Workforce\Application\Actions;

use App\Domains\Workforce\Domain\Rules\DriverContractRules;
use App\Domains\Fleet\Application\Notifications\FleetNotifications;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Domains\Fleet\Domain\Models\VehiclePause;
use App\Shared\Http\ApiException;
use Illuminate\Support\Facades\DB;

/** Supprimer un contrat agent — la règle, ex-`DriverContractService::delete()`, vit ci-dessous. */
final class DeleteDriverContract
{
    public function __construct(
        private readonly UndoDriverContractEnd $undoEnd,
        private readonly SyncDriverAvailability $syncAvailability,
        private readonly FleetNotifications $notifier,
    ) {}

    public function __invoke(DriverContract $contract): void
    {
        if ($contract->isProvisional() && $contract->status === 'active') {
            $this->deleteProvisional($contract);

            return;
        }

        $this->deleteContract($contract);
    }

    /**
     * L'agent ne vient pas (2026-12-09) : son contrat provisoire n'a rien produit, il s'efface.
     * Rien n'avait été fermé ni mis en service à sa création — pas de fin à défaire, pas de pause
     * « changement d'agent » à rouvrir. Le propriétaire apprend que l'arrivée est annulée.
     */
    private function deleteProvisional(DriverContract $contract): void
    {
        [$vehicle, $plannedOn, $driver] = DB::transaction(function () use ($contract) {
            $contract = DriverContract::query()->lockForUpdate()->with(['vehicle.owner', 'driver'])->findOrFail($contract->id);
            if (! $contract->isProvisional() || DriverContractRules::hasHistory($contract)) {
                throw new ApiException(409, 'DRIVER_CONTRACT_NOT_DELETABLE', 'Impossible de supprimer ce contrat : il a des pauses ou des paiements.');
            }

            $planned = $contract->start_date->copy();
            $contract->delete();
            if ($contract->driver) {
                ($this->syncAvailability)($contract->driver->refresh());
            }

            return [$contract->vehicle, $planned, $contract->driver];
        });

        if ($vehicle) {
            $this->notifier->agentArrivalCancelled($vehicle, $plannedOn);
        }
    }

    /**
     * Supprime un contrat terminé qui n'a pas servi.
     *
     * Décidé le 2026-09-26, comme pour les contrats véhicule : un contrat qui a des pauses
     * agent ou des paiements ne se supprime plus. Leurs clés passeraient à null, et les
     * pauses sortiraient du solde de l'agent, calculé contrat par contrat.
     *
     * Des `ApiException` : le Blade les affiche en message flash comme avant.
     */
    private function deleteContract(DriverContract $contract): void
    {
        // Relu sous verrou : une réouverture concurrente a pu le rendre actif entre-temps.
        DB::transaction(function () use ($contract) {
            $contract = DriverContract::query()->lockForUpdate()->findOrFail($contract->id);

            if ($contract->status === 'active') {
                throw new ApiException(
                    409,
                    'DRIVER_CONTRACT_ACTIVE',
                    'Un contrat actif ne peut pas être supprimé. Terminez-le d\'abord.'
                );
            }

            if (DriverContractRules::hasHistory($contract)) {
                throw new ApiException(
                    409,
                    'DRIVER_CONTRACT_NOT_DELETABLE',
                    'Impossible de supprimer ce contrat : il a des pauses ou des paiements.'
                );
            }

            // La fin du contrat est défaite avec lui (2026-10-21) : sa pause `agent_change`
            // resterait ouverte, et le véhicule hors de toute liste.
            ($this->undoEnd)($contract);
            $this->reopenPreviousAgentChange($contract);
            $contract->delete();
        });
    }

    /**
     * Une reconduction avait fermé la pause `agent_change` de l'agent précédent la VEILLE de
     * son début (`EndVehiclePauseBeforeAgentStart`). Supprimer cette reconduction rouvre cette
     * pause : sans cela, le véhicule repasserait « Actif » sans agent — l'incident même que la
     * règle du 2026-10-21 fait disparaître.
     */
    private function reopenPreviousAgentChange(DriverContract $contract): void
    {
        if ($contract->start_date === null) {
            return;
        }

        $previous = VehiclePause::query()
            ->where('vehicle_id', $contract->vehicle_id)
            ->where('reason_type', 'agent_change')
            ->whereDate('end_date', $contract->start_date->copy()->subDay())
            ->first();

        if ($previous) {
            $previous->update(['end_date' => null]);
            $contract->vehicle?->update(['is_active' => false]);
        }
    }
}
