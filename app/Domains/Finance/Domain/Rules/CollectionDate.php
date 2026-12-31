<?php

namespace App\Domains\Finance\Domain\Rules;

/**
 * Le jour où un paiement compte dans une période : celui de son encaissement.
 *
 * ⚠️ Avant octobre 2026, ce jour n'était pas enregistré. La reprise y a mis la date de dernière
 * modification de la ligne, ce qui entasserait des mois de paiements sur quelques jours : un
 * paiement dû avant cette date se lit donc au jour dû. Les données ne sont pas touchées.
 */
final class CollectionDate
{
    /** Le premier jour dû dont l'encaissement est réellement connu. */
    public const KNOWN_FROM = '2026-10-01';

    /** L'expression SQL de ce jour, sur la table `payments`. */
    public static function sql(): string
    {
        return "(CASE WHEN payments.payment_date < '".self::KNOWN_FROM."' THEN payments.payment_date ELSE COALESCE(payments.collected_on, payments.payment_date) END)";
    }
}
