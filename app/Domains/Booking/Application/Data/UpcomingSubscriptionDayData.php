<?php

namespace App\Domains\Booking\Application\Data;

use App\Shared\Data\BaseData;

/** Une journée d'abonnement à venir, pas encore générée, sur la fiche de l'abonnement. */
final class UpcomingSubscriptionDayData extends BaseData
{
    public function __construct(
        /** La date, `YYYY-MM-DD`. */
        public string $date,
        /** Son rang dans l'abonnement : J{number}. */
        public int $number,
        /** Un rattrapage d'un trajet que personne n'a pris. */
        public bool $isMakeup,
    ) {}
}
