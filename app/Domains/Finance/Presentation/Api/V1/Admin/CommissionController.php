<?php

namespace App\Domains\Finance\Presentation\Api\V1\Admin;

use App\Domains\Finance\Application\Actions\CancelCommission;
use App\Domains\Finance\Application\Actions\ListCommissions;
use App\Domains\Finance\Application\Data\AdminCommissionData;
use App\Domains\Finance\Application\Data\AdminCommissionPageData;
use App\Domains\Finance\Application\Journal\FinanceJournal;
use App\Domains\Finance\Domain\Models\Commission;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;

/** Les commissions, vues de l'administration — ex-Admin\CommissionController (P1). */
#[Group('Finance — Admin')]
final class CommissionController
{
    use GuardsInternalFailures;

    /** Chaque écriture est tracée APRÈS sa réussite : voir `FinanceJournal`. */
    public function __construct(private readonly FinanceJournal $journal) {}

    public function index(Request $request, ListCommissions $list): AdminCommissionPageData
    {
        return $this->guard($request, 'la liste des commissions', 'La liste des commissions n\'a pas pu être chargée. Réessayez.', 'ADMIN_COMMISSIONS_FAILED',
            fn () => $list($request->query()));
    }

    public function show(Request $request, string $commissionId): AdminCommissionData
    {
        return $this->guard($request, 'la fiche de la commission', 'Cette commission n\'a pas pu être chargée. Réessayez.', 'ADMIN_COMMISSION_FAILED',
            fn () => AdminCommissionData::fromModel(Commission::with(['driver.user', 'booking'])->findOrFail($commissionId)));
    }

    public function cancel(Request $request, string $commissionId, CancelCommission $cancel): AdminCommissionData
    {
        return $this->guard($request, 'l\'annulation de la commission', 'Cette commission n\'a pas pu être annulée.', 'COMMISSION_CANCEL_FAILED',
            function () use ($commissionId, $cancel) {
                $cancelled = $cancel($commissionId);
                $this->journal->commissionCancelled(Commission::with(['driver.user', 'booking'])->findOrFail($commissionId));

                return $cancelled;
            });
    }
}
