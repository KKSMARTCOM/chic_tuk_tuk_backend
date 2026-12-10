<?php

namespace App\Domains\Workforce\Application\Actions;

use App\Domains\Workforce\Application\Data\DriverLeavesData;
use App\Domains\Workforce\Domain\Models\Driver;

/**
 * Les pauses d'un agent, et son solde — ex-DriverLeaveController::index() et create().
 *
 * Les deux méthodes Blade sont réunies : `create()` ne servait qu'à afficher un
 * formulaire, et son seul apport était `canRequest`. Une API n'a pas besoin d'un
 * endpoint pour ouvrir un formulaire — la donnée voyage avec la liste.
 */
final class ListDriverLeaves
{
    public function __invoke(Driver $driver): DriverLeavesData
    {
        return DriverLeavesData::fromArray($this->read($driver));
    }

    /** @return array<string, mixed> */
    private function read(Driver $driver): array
    {
        $demandes = fn (string $statut) => $driver->leaveRequests()->where('status', $statut);

        $enAttente = $demandes('pending')->orderByDesc('created_at')->get();
        $enCours = $demandes('ongoing')->first();

        $contract = $driver->activeDriverContract;
        $started = $contract !== null && ! $contract->isProvisional();

        return [
            'solde' => [
                'leave_days_per_month' => $driver->getLeaveDaysPerMonth(),
                'total_leave_days' => $driver->getTotalLeaveDays(),
                // Recompté depuis les pauses terminées : la colonne `leave_days_used` avait
                // dérivé de la réalité sur des agents existants.
                'leave_days_used' => $driver->getLeaveDaysTaken(),
                'available_leave_days' => $driver->available_leave_days,
                'remaining_leave_days' => $driver->getRemainingLeaveDays(),
            ],
            'pending' => $enAttente,
            'ongoing' => $enCours,
            'history' => $demandes('completed')->orderByDesc('start_date')->get(),
            'rejected' => $demandes('rejected')->orderByDesc('created_at')->get(),
            // Ce que `create()` calculait pour décider d'afficher le formulaire.
            'can_request' => $enAttente->isEmpty() && ! $enCours && $started,
            'contract_started' => $started,
            'contract_start_date' => $contract?->start_date?->toDateString(),
        ];
    }
}
