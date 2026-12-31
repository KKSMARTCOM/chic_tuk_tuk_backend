<?php

namespace App\Shared\Data;

/**
 * Les totaux d'un jour dans une liste groupée par jour. Ils portent sur le jour entier, y compris
 * ses lignes des autres pages, avec la recherche et les filtres en cours.
 */
final class ListDayData extends BaseData
{
    public function __construct(
        /** Un jour du Bénin (`AAAA-MM-JJ`). */
        public string $date,
        public int $count,
        /** La somme des montants ; `null` pour une liste qui n'en compte pas. */
        public ?float $amount = null,
        /** Les courses qui attendent un agent ; `null` ailleurs que dans les réservations. */
        public ?int $unassigned = null,
        /** Les paiements en attente ; `null` ailleurs que dans les paiements. */
        public ?int $pending = null,
    ) {}
}
