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
    /** Paiements de contrat en attente, au jour dû. */
    case PendingContractPayments;
    /** Commissions actives, au jour où leur course se termine. */
    case GeneratedCommissions;
    /** Courses terminées hors abonnement, retours compris. */
    case SimpleRides;
    /** Courses terminées d'un abonnement, premier jour compris. */
    case SubscriptionRides;
    /** Revenu net des fiches validées, au mois qui suit celui de la fiche : celui où il se verse. */
    case NetStatements;
}
