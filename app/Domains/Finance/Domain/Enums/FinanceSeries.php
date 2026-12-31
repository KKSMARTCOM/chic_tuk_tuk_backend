<?php

namespace App\Domains\Finance\Domain\Enums;

/** Une suite de montants datés, lue par `ReadFinanceSeries`. */
enum FinanceSeries
{
    /** Paiements de contrat validés, au jour encaissé. */
    case ContractPayments;
    /** Paiements de commission validés, au jour encaissé. */
    case PaidCommissions;
    /** Prix des courses terminées, au jour où elles se terminent. */
    case Rides;
    /** Versements enregistrés, au jour où ils sont faits. */
    case Disbursements;
}
