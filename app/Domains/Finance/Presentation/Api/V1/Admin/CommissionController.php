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
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\Request;

/** Les commissions, vues de l'administration — ex-Admin\CommissionController (P1). */
#[Group('Finance — Admin')]
final class CommissionController
{
    use GuardsInternalFailures;

    /** Chaque écriture est tracée APRÈS sa réussite : voir `FinanceJournal`. */
    public function __construct(private readonly FinanceJournal $journal) {}

    /**
     * La liste des commissions.
     *
     * Une commission naît de chaque course terminée hors abonnement. Paginée et triée par l'API ;
     * les compteurs (`stats`) portent sur toute la table, quels que soient les filtres.
     *
     * `400 INVALID_LIST_QUERY` : un filtre ou un tri hors liste.
     */
    #[QueryParameter('filter[driver_id]', 'L\'agent (identifiant de l\'agent, pas de son compte).', type: 'string')]
    #[QueryParameter('filter[status]', '`active` (due) ou `cancelled` (annulée).', type: 'string')]
    #[QueryParameter('filter[search]', 'Contenu dans le nom de l\'agent ou le numéro de la course, sans casse.', type: 'string')]
    #[QueryParameter('sort', 'Un de `amount`, `date`, `created_at` ; `-` devant pour l\'ordre décroissant. Par défaut `-created_at`.', type: 'string', default: '-created_at')]
    #[QueryParameter('page', 'Numéro de page.', type: 'int', default: 1)]
    #[QueryParameter('per_page', 'Commissions par page, au plus 100.', type: 'int', default: 25)]
    public function index(Request $request, ListCommissions $list): AdminCommissionPageData
    {
        return $this->guard($request, 'la liste des commissions', 'La liste des commissions n\'a pas pu être chargée. Réessayez.', 'ADMIN_COMMISSIONS_FAILED',
            fn () => $list($request->query()));
    }

    /**
     * La fiche d'une commission.
     *
     * `404` : commission introuvable.
     */
    public function show(Request $request, string $commissionId): AdminCommissionData
    {
        return $this->guard($request, 'la fiche de la commission', 'Cette commission n\'a pas pu être chargée. Réessayez.', 'ADMIN_COMMISSION_FAILED',
            fn () => AdminCommissionData::fromModel(Commission::with(['driver.user', 'booking'])->findOrFail($commissionId)));
    }

    /**
     * Annuler une commission.
     *
     * Une commission ne se supprime pas : annulée, elle reste visible et ne compte plus dans ce que
     * l'agent doit. Réservé à l'administrateur.
     *
     * `409 COMMISSION_ALREADY_CANCELLED` : déjà annulée.
     */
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
