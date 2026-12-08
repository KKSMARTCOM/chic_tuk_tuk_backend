<?php

namespace App\Domains\Finance\Application\Actions;

use App\Shared\Support\BeninDate;
use App\Domains\Fleet\Application\Journal\FleetJournal;
use App\Domains\Finance\Application\Jobs\IssueRemunerationStatement;
use App\Domains\Finance\Domain\Rules\ChargeLedger;
use App\Domains\Finance\Domain\Rules\ContractTargets;
use App\Domains\Finance\Domain\Rules\StatementFigures;
use App\Domains\Finance\Application\Notifications\FinanceNotifications;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Shared\Http\ApiException;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Valider une fiche : la figer, la numéroter, rattacher ses paiements.
 *
 * Une transaction, puis — APRÈS elle — la tâche qui produit le PDF, notifie et envoie
 * l'e-mail : un e-mail parti pour une transaction annulée annoncerait une fiche qui
 * n'existe pas.
 */
final class ValidateRemunerationStatement
{
    public function __construct(
        private readonly BuildStatementFigures $figures,
        private readonly FleetJournal $journal,
        private readonly FinanceNotifications $notifier,
    ) {}

    public function __invoke(RemunerationStatement $statement, User $by, ?Carbon $issuedOn = null, bool $send = true): RemunerationStatement
    {
        if ($send && ! RemunerationStatement::visibleToOwners()) {
            throw new ApiException(409, 'STATEMENTS_HIDDEN_FROM_OWNERS', 'Les fiches sont cachées aux propriétaires le temps de la reconstitution : validez sans envoyer.');
        }

        $reached = [];
        DB::transaction(function () use (&$statement, &$reached, $by, $issuedOn, $send) {
            // ⚠️ Un verrou par mois : deux validations simultanées prendraient sinon le même
            // numéro. Verrou de TRANSACTION, relâché au commit.
            DB::select('SELECT pg_advisory_xact_lock(?)', [crc32('remuneration-'.$statement->monthKey())]);

            $statement = RemunerationStatement::query()->lockForUpdate()->findOrFail($statement->id);
            // Le contrat véhicule, que verrouillent aussi la validation et la correction d'un
            // paiement : un encaissement ne se glisse pas pendant qu'on fige la fiche (2026-10-01).
            VehicleContract::query()->lockForUpdate()->find($statement->vehicle_contract_id);
            if ($statement->status !== 'draft') {
                throw new ApiException(409, 'STATEMENT_NOT_DRAFT', 'Cette fiche n\'est plus un brouillon.');
            }
            // Après la fin d'un contrat soldé, les recettes reviennent à l'agence (2026-10-12).
            $end = $statement->contract->end_date;
            if ($end !== null && $statement->month->gt($end)) {
                throw new ApiException(409, 'STATEMENT_AFTER_CONTRACT_END', 'Ce mois est après la fin du contrat ('.$end->format('d/m/Y').') : pas de fiche.');
            }
            if ($this->previousIsPending($statement)) {
                throw new ApiException(409, 'STATEMENT_PREVIOUS_NOT_VALIDATED', 'La fiche du mois précédent doit être validée d\'abord.');
            }
            if ($this->monthIsNotOver($statement)) {
                throw new ApiException(409, 'STATEMENT_MONTH_NOT_OVER', 'Le mois n\'est pas terminé : ses chiffres ne sont que partiels.');
            }

            $issuedOn ??= $statement->issued_on ?? BeninDate::startOfToday();
            $issueViolations = $this->issueDateViolations($statement, $issuedOn);
            if ($issueViolations !== []) {
                throw ValidationException::withMessages($issueViolations);
            }
            // Les chiffres se lisent à la date d'établissement (2026-10-01).
            $statement->issued_on = $issuedOn;

            $figures = ($this->figures)($statement->contract, $statement->monthKey(), $statement);
            $violations = $this->violations($figures);
            if ($violations !== []) {
                throw ValidationException::withMessages($violations);
            }

            $ids = [...$figures->revenuePaymentIds, ...$figures->recoveredPaymentIds];
            $attached = Payment::query()->whereIn('id', $ids)->whereNull('remuneration_statement_id')
                ->update(['remuneration_statement_id' => $statement->id]);
            if ($attached !== count($ids)) {
                throw new ApiException(409, 'STATEMENT_PAYMENTS_CHANGED', 'Des paiements ont changé pendant la validation. Rechargez la fiche.');
            }

            // Le dernier rang attribué du mois, jamais un compte des fiches : un numéro ne
            // désigne qu'une fiche, même après la purge des fiches annulées (2026-10-01).
            $rank = DB::selectOne(
                'INSERT INTO remuneration_statement_numbers (month, last_rank) VALUES (?, 1)
                 ON CONFLICT (month) DO UPDATE SET last_rank = remuneration_statement_numbers.last_rank + 1
                 RETURNING last_rank',
                [$statement->month->toDateString()],
            )->last_rank;
            $charges = collect($figures->charges)->keyBy('key');

            $statement->update([
                'status' => 'validated',
                'number' => sprintf('FR-%s-%03d', $statement->month->format('Y-m'), $rank),
                'figures' => $figures->toArray(),
                'balance_due' => $figures->balanceDue,
                'deducted_internet' => $charges['internet']['deducted'],
                'deducted_spotify' => $charges['spotify']['deducted'],
                'deducted_manager' => $charges['manager']['deducted'],
                'repair_deducted' => $figures->repairDeducted,
                'validated_by' => $by->id,
                'validated_at' => now(),
                'issued_on' => $issuedOn->toDateString(),
                'delivery' => $send ? 'email' : 'none',
            ]);

            // Les cumuls atteints par cette fiche (2026-10-12) : posés une fois.
            $contract = $statement->contract;
            $targets = [
                'revenue' => ['revenue_reached_month', $figures->cumulativeRevenue, ContractTargets::revenue($contract)],
                'charges' => ['charges_reached_month', $figures->cumulativeCharges, ContractTargets::charges($contract)],
            ];
            foreach ($targets as $target => [$column, $cumulative, $total]) {
                if ($contract->{$column} === null && ContractTargets::isReached($cumulative, $total)) {
                    $contract->{$column} = $statement->month->toDateString();
                    $reached[] = $target;
                }
            }
            if ($reached !== []) {
                $contract->save();
                foreach ($reached as $target) {
                    $this->journal->vehicleContractTargetReached($contract, $target, $statement->monthKey());
                }
            }
        });

        // Après la transaction : une notification ne fait jamais échouer la validation.
        if ($reached !== []) {
            $contract = $statement->contract->refresh();
            foreach ($reached as $target) {
                $this->notifier->contractTargetReached($contract, $target, $statement->month);
            }
            if ($contract->isReadyToSettle()) {
                $this->notifier->contractReadyToSettle($contract);
            }
        }

        IssueRemunerationStatement::dispatch($statement->id);

        return $statement->refresh();
    }

    /**
     * Les refus prévisibles, en phrases, pour que l'écran les annonce AVANT le clic. Mêmes
     * règles que la validation : l'écran ne doit jamais promettre ce que l'API refusera.
     *
     * @return list<string>
     */
    public function blockers(RemunerationStatement $statement, StatementFigures $figures): array
    {
        $blockers = [];

        if ($this->previousIsPending($statement)) {
            $blockers[] = 'La fiche du mois précédent doit être validée d\'abord.';
        }
        if ($this->monthIsNotOver($statement)) {
            $blockers[] = 'Le mois n\'est pas terminé : ses chiffres ne sont que partiels.';
        }
        // Une date d'établissement saisie peut être devenue invalide depuis (la fiche du mois
        // précédent revalidée plus tard) : l'écran le dit avant le clic (2026-10-01).
        if ($statement->issued_on !== null) {
            $blockers = [...$blockers, ...array_values($this->issueDateViolations($statement, $statement->issued_on))];
        }

        return [...$blockers, ...array_values($this->violations($figures))];
    }

    /**
     * Un brouillon du mois en cours peut se générer et se relire, pas se valider : il
     * partirait chez le propriétaire avec des chiffres partiels.
     */
    private function monthIsNotOver(RemunerationStatement $statement): bool
    {
        return $statement->month->copy()->endOfMonth()->gte(now());
    }

    /**
     * La date d'établissement : après la fin du mois, pas dans le futur, et jamais avant
     * celle de la fiche validée du mois précédent (2026-10-01).
     *
     * @return array<string, string>
     */
    public function issueDateViolations(RemunerationStatement $statement, Carbon $issuedOn): array
    {
        $issuedOn = $issuedOn->copy()->startOfDay();
        if ($issuedOn->lte($statement->month->copy()->endOfMonth())) {
            return ['issued_on' => 'La date d\'établissement doit suivre la fin du mois de la fiche.'];
        }
        if ($issuedOn->gt(BeninDate::startOfToday())) {
            return ['issued_on' => 'La date d\'établissement ne peut pas être dans le futur.'];
        }
        $previous = RemunerationStatement::query()
            ->where('vehicle_contract_id', $statement->vehicle_contract_id)
            ->where('status', 'validated')
            ->whereDate('month', $statement->month->copy()->subMonthNoOverflow())
            ->first();
        if ($previous?->issued_on !== null && $issuedOn->lt($previous->issued_on)) {
            return ['issued_on' => 'La date d\'établissement ne peut pas précéder celle de la fiche du mois précédent ('.$previous->issued_on->format('d/m/Y').').'];
        }

        return [];
    }

    private function previousIsPending(RemunerationStatement $statement): bool
    {
        $previous = RemunerationStatement::query()
            ->where('vehicle_contract_id', $statement->vehicle_contract_id)
            ->where('status', '!=', 'cancelled')
            ->whereDate('month', $statement->month->copy()->subMonthNoOverflow())
            ->first();

        return $previous !== null && $previous->status !== 'validated';
    }

    /** @return array<string, string> */
    private function violations(StatementFigures $figures): array
    {
        $violations = ChargeLedger::repairViolations($figures) ?: ChargeLedger::violationsFor($figures);

        // Un jour comptabilisé est un jour payé : un écart entre les jours et l'argent reçu se
        // corrige avant la validation, jamais après (2026-10-22).
        if (abs($figures->gap) >= 0.01) {
            $fcfa = fn (float $amount) => number_format($amount, 0, ',', ' ').' F';
            $violations['gap'] = "Les jours comptabilisés ({$figures->countedDays} × {$fcfa($figures->dailyAmount)} = {$fcfa($figures->totalRevenue)})"
                ." ne correspondent pas à l'argent reçu ({$fcfa($figures->receivedAmount)}) : ".implode(' ; ', $figures->gapCauses);
        }

        if ($figures->stoppedDayPayments > 0) {
            $violations['stopped_days'] = "{$figures->stoppedDayPayments} paiement(s) tombent sur des jours de pause ou d'immobilisation : à annuler avant la validation.";
        }

        return $violations;
    }
}
