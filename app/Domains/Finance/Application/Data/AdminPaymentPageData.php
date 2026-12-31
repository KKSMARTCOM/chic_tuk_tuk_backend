<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;
use App\Shared\Data\ListDayData;
use App\Shared\Data\ListTotalData;
use App\Shared\Data\PaginationData;

/** Une page de la liste filtrée des paiements, avec ses nombres par statut, son total et les totaux de ses jours. */
final class AdminPaymentPageData extends BaseData
{
    public function __construct(
        /** @var array<int, AdminPaymentData> */
        public array $payments,
        public PaginationData $pagination,
        /** Les cartes de l'ancien écran, sur tous les paiements ; `null` avec `compact=1`. */
        public ?AdminPaymentStatsData $stats,
        /** @var array<int, AdminPaymentDriverOptionData> tous les agents, par nom ; vide avec `compact=1` */
        public array $drivers,
        /** @var array<string, int> le nombre de paiements de chaque statut, avec la recherche et les filtres en cours */
        public array $counts,
        public ListTotalData $total,
        /** @var list<ListDayData> les jours de la page, rendus avec le tri par date */
        public array $days,
    ) {}
}
