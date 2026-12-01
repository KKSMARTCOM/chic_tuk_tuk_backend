<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;

/** Historique paginé des paiements de commissions et de revenus d'abonnement. */
final class DriverPaymentHistoryPageData extends BaseData
{
    /**
     * @param  array<int, DriverPaymentHistoryData>  $data
     */
    public function __construct(
        public array $data,
        public int $currentPage,
        public int $lastPage,
        public int $perPage,
        public int $total,
    ) {}
}
