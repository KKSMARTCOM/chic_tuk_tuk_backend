<?php

namespace App\Domains\Finance\Application\Actions;

use App\Shared\Support\BeninDate;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Les garde-fous de la date d'encaissement (2026-10-01).
 *
 * Une date antérieure ou égale à la date d'établissement d'une fiche VALIDÉE qui aurait
 * dû compter ce paiement — celle de son mois ou d'un mois suivant — est refusée : le
 * paiement se glisserait sinon en silence dans une fiche ultérieure.
 */
final class CheckCollectionDate
{
    public function __invoke(Payment $payment, Carbon $collectedOn): void
    {
        if ($collectedOn->copy()->startOfDay()->gt(BeninDate::startOfToday())) {
            throw ValidationException::withMessages(['collected_on' => 'La date d\'encaissement ne peut pas être dans le futur.']);
        }
        if ($payment->vehicle_contract_id === null || $payment->payment_month === null) {
            return;
        }
        // Avant la mise en service, un paiement n'entre dans aucune fiche, même en recouvré :
        // aucune ne peut l'avoir manqué.
        if ($payment->payment_month->format('Y-m') < (string) config('remuneration.first_month')) {
            return;
        }

        $blocking = RemunerationStatement::query()
            ->where('vehicle_contract_id', $payment->vehicle_contract_id)
            ->where('status', 'validated')
            ->whereDate('month', '>=', $payment->payment_month)
            ->whereNotNull('issued_on')
            ->whereDate('issued_on', '>=', $collectedOn)
            ->orderBy('month')
            ->first();

        if ($blocking !== null) {
            $month = $blocking->month->locale('fr')->translatedFormat('F Y');
            $article = preg_match('/^[aeiouyh]/i', $month) ? 'd\'' : 'de ';
            throw ValidationException::withMessages(['collected_on' => "La fiche {$article}{$month} est déjà arrêtée au {$blocking->issued_on->format('d/m/Y')} : cet encaissement aurait dû y figurer. Annulez-la d'abord, ou choisissez une date postérieure."]);
        }
    }
}
