<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Rules\CompletionDate;
use App\Domains\Finance\Domain\Models\OwnerDisbursement;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Finance\Domain\Rules\CollectionDate;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Shared\Support\BeninDate;

/**
 * Le premier jour d'activité, d'où part « Depuis le début » : premier contrat propriétaire ou
 * première course terminée. Un paiement validé ou un versement plus ancien le recule, pour
 * qu'aucun montant ne reste hors de la période. Aujourd'hui tant qu'il n'y a rien.
 */
final class FindFirstActivityDay
{
    public function __invoke(): string
    {
        $days = array_filter([
            VehicleContract::query()->where('status', '!=', 'cancelled')->toBase()->min('start_date'),
            Booking::query()->where('status', 'completed')->toBase()->selectRaw('min('.CompletionDate::sql().') as day')->value('day'),
            Payment::query()->where('status', 'completed')->toBase()->selectRaw('min('.CollectionDate::sql().') as day')->value('day'),
            OwnerDisbursement::query()->where('status', 'recorded')->toBase()->min('paid_on'),
        ]);

        return min([...array_map(fn (string $day) => substr($day, 0, 10), $days), BeninDate::today()]);
    }
}
