<?php

namespace App\Domains\Finance\Application\Data;

use App\Domains\Finance\Domain\Enums\RemunerationStatementStatus;
use App\Domains\Finance\Domain\Rules\StatementFigures;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use App\Shared\Data\BaseData;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScriptType;

/**
 * Le détail d'une fiche de rémunération, pour sa relecture.
 *
 * `blocking` annonce AVANT le clic ce que la validation refuserait : l'écran ne propose
 * jamais ce que l'API refusera.
 */
final class RemunerationStatementDetailData extends BaseData
{
    public function __construct(
        public string $id,
        public ?string $number,
        #[TypeScriptType(RemunerationStatementStatus::class)]
        public string $status,
        public string $statusLabel,
        /** `Y-m` */
        public string $month,
        public ?string $note,
        public bool $isFirstStatement,
        public bool $canValidate,
        /** @var string[] */
        public array $blocking,
        public StatementFiguresData $figures,
        public RemunerationStatementOpeningData $opening,
        /** La saisie brute de la réparation ouverte sur cette fiche (2026-11-09), pour préremplir. */
        public ?float $repairOpened,
        /** La retenue saisie, null = la valeur proposée : vide, le formulaire suit la proposition. */
        public ?float $repairDeducted,
        public ?string $validatedAt,
        public ?string $validatedByName,
        public ?string $sentAt,
        public ?string $cancelledAt,
        public ?string $cancelReason,
        public ?string $replacesId,
        public ?string $replacedById,
        public bool $hasPdf,
        /** La date d'établissement (2026-10-01). */
        public ?string $issuedOn = null,
        #[LiteralTypeScriptType("'email' | 'none'")]
        public string $delivery = 'email',
        #[LiteralTypeScriptType("'ready' | 'preparing' | 'expired'")]
        public string $pdfState = 'preparing',
        public int $ownerDownloadCount = 0,
        /** L'adresse ACTUELLE du propriétaire, celle où partirait un envoi (2026-10-02). */
        public ?string $ownerEmail = null,
        /** Le dossier du propriétaire du véhicule, pour le lien de la fiche (2026-11-04). */
        public ?string $ownerId = null,
        /**
         * Les fiches du même contrat, par mois, la fiche ouverte comprise (2026-10-07). Les
         * annulées n'y sont pas — une fiche de remplacement les suit —, sauf la fiche
         * ouverte elle-même.
         *
         * @var array<int, RemunerationStatementSiblingData>
         */
        public array $siblings = [],
    ) {}

    /** @param  list<string>  $blocking */
    public static function fromStatement(RemunerationStatement $statement, StatementFigures $figures, array $blocking): self
    {
        $status = RemunerationStatementStatus::from($statement->status);

        return new self(
            id: $statement->id,
            number: $statement->number,
            status: $status->value,
            statusLabel: $status->label(),
            month: $statement->monthKey(),
            note: $statement->note,
            isFirstStatement: $figures->isFirstStatement,
            canValidate: $status === RemunerationStatementStatus::Draft && $blocking === [],
            blocking: array_values($blocking),
            figures: StatementFiguresData::fromFigures($figures),
            opening: new RemunerationStatementOpeningData(
                internet: (float) $statement->opening_internet,
                spotify: (float) $statement->opening_spotify,
                manager: (float) $statement->opening_manager,
            ),
            repairOpened: $statement->repair_opened !== null ? (float) $statement->repair_opened : null,
            repairDeducted: $statement->repair_deducted !== null ? (float) $statement->repair_deducted : null,
            validatedAt: $statement->validated_at?->toIso8601String(),
            validatedByName: $statement->validator?->name,
            sentAt: $statement->sent_at?->toIso8601String(),
            cancelledAt: $statement->cancelled_at?->toIso8601String(),
            cancelReason: $statement->cancel_reason,
            replacesId: $statement->replaces_id,
            replacedById: RemunerationStatement::query()->where('replaces_id', $statement->id)->value('id'),
            hasPdf: $statement->pdf_path !== null,
            issuedOn: $statement->issued_on?->toDateString(),
            delivery: (string) ($statement->delivery ?? 'email'),
            pdfState: $statement->pdfState(),
            ownerDownloadCount: (int) $statement->owner_download_count,
            ownerEmail: $statement->contract?->vehicle?->owner?->email,
            ownerId: $statement->contract?->vehicle?->owner_id,
            siblings: RemunerationStatement::query()
                ->where('vehicle_contract_id', $statement->vehicle_contract_id)
                ->where(fn ($q) => $q->where('status', '!=', RemunerationStatementStatus::Cancelled->value)->orWhere('id', $statement->id))
                // Dans un mois, l'annulée avant celle qui la remplace.
                ->orderBy('month')->orderByRaw("status <> 'cancelled'")->orderBy('created_at')->orderBy('id')
                ->get()
                ->map(fn (RemunerationStatement $s) => RemunerationStatementSiblingData::fromStatement($s))
                ->all(),
        );
    }
}
