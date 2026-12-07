<?php

namespace App\Domains\Finance\Application\Jobs;

use App\Domains\Finance\Application\Actions\PresentStatementFigures;
use App\Domains\Finance\Application\Journal\FinanceJournal;
use App\Domains\Finance\Application\Mail\RemunerationStatementMail;
use App\Domains\Finance\Application\RemunerationStatementPdf;
use App\Domains\Finance\Application\Notifications\FinanceNotifications;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/**
 * Après la validation : le PDF, la notification, l'e-mail.
 *
 * Relançable : un PDF déjà rangé n'est pas refait, une fiche déjà envoyée ne repart pas.
 * Tant que le PDF n'est pas rangé, le propriétaire voit la fiche « en préparation ». Un
 * e-mail qui échoue n'annule jamais la validation : il part en file, et ses échecs vont au
 * journal applicatif.
 */
final class IssueRemunerationStatement implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public readonly string $statementId) {}

    public function handle(RemunerationStatementPdf $pdf, FinanceNotifications $notifier, FinanceJournal $journal): void
    {
        $statement = RemunerationStatement::with('contract.vehicle.owner')->find($this->statementId);
        if (! $statement || $statement->status !== 'validated' || $statement->sent_at !== null) {
            return;
        }

        if ($statement->pdf_path === null && $statement->pdf_purged_at === null) {
            $path = sprintf('statements/%s/%s.pdf', $statement->month->format('Y'), $statement->number);
            Storage::disk('local')->put($path, $pdf->render(
                app(PresentStatementFigures::class)($statement), $statement->number, false, $statement->issued_on ?? $statement->validated_at,
            ));
            $statement->update(['pdf_path' => $path, 'pdf_generated_at' => now()]);
        }

        // Une fiche reconstituée ne part pas : le propriétaire a déjà son exemplaire papier
        // (2026-10-01).
        if ($statement->delivery === 'none') {
            return;
        }

        $notifier->remunerationStatementIssued($statement);

        $owner = $statement->contract->vehicle?->owner;
        if ($owner?->email) {
            Mail::to($owner->email)->queue(new RemunerationStatementMail($statement));
        }

        $statement->update(['sent_at' => now()]);
        $journal->remunerationStatementSent($statement);
    }
}
