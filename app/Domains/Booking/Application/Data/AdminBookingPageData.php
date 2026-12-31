<?php

namespace App\Domains\Booking\Application\Data;

use App\Shared\Data\BaseData;
use App\Shared\Data\ListDayData;

/**
 * Une page de la liste des réservations.
 *
 * Même enveloppe que `BookingHistoryPageData`, et pour la même raison : le format de
 * pagination par défaut de Laravel embarque une quinzaine de champs dont des URL absolues
 * vers le domaine de l'API, inutiles à un front qui construit ses propres liens.
 */
final class AdminBookingPageData extends BaseData
{
    public function __construct(
        /** @var array<int, AdminBookingListItemData> */
        public array $data,
        public int $currentPage,
        public int $lastPage,
        public int $perPage,
        public int $total,
        /** @var array<string, int> le nombre de réservations de chaque état, avec la recherche et les filtres en cours */
        public array $counts,
        /** @var list<ListDayData> les jours de la page, rendus avec le tri par départ */
        public array $days,
        /** @var array<int, AdminBookingDriverOptionData> tous les agents, par nom ; vide avec `compact=1` */
        public array $drivers = [],
    ) {}
}
