<?php

namespace App\Domains\Finance\Presentation\Api\V1\Owner;

use App\Domains\Finance\Application\Actions\FindOwnerDisbursementProof;
use App\Domains\Finance\Application\Actions\ShowOwnerDisbursements;
use App\Domains\Finance\Application\Data\OwnerDisbursementsData;
use App\Shared\Http\ApiDocs\FileResponse;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Les versements, côté propriétaire (2026-10-22). La portée passe par le VÉHICULE du
 * propriétaire, puis par SES contrats sur ce véhicule. Hors portée : 404.
 */
#[Group('Finance — Propriétaire')]
final class DisbursementController
{
    use GuardsInternalFailures;

    private const FAILED = 'Les versements n\'ont pas pu être chargés. Réessayez.';

    /**
     * Les versements reçus pour un véhicule.
     *
     * Le résumé (cumul du revenu net, revenu versé, dû) ne porte jamais de montant négatif ; chaque
     * versement porte sa date (`paid_on`, un jour du Bénin), son montant et `has_proof`. Seulement
     * les contrats du propriétaire sur ce véhicule. `summary` et `disbursements` valent `null` tant
     * que les fiches ne sont pas ouvertes aux propriétaires.
     *
     * `404` : véhicule qui n'est pas le sien (jamais `403`).
     */
    public function index(Request $request, string $id, ShowOwnerDisbursements $show): OwnerDisbursementsData
    {
        return $this->guard($request, 'la lecture des versements', self::FAILED, 'OWNER_DISBURSEMENTS_READ_FAILED',
            fn () => $show($request->user()->id, $id));
    }

    /**
     * La preuve d'un versement.
     *
     * `404` : versement d'autrui, annulé, sans preuve, ou fiches pas encore ouvertes aux propriétaires (jamais `403`).
     */
    #[FileResponse]
    public function proof(Request $request, string $id, FindOwnerDisbursementProof $find): StreamedResponse
    {
        return $this->guard($request, 'la preuve d\'un versement', self::FAILED, 'OWNER_DISBURSEMENT_PROOF_FAILED',
            function () use ($request, $id, $find) {
                $disbursement = $find($request->user()->id, $id);

                return Storage::disk('local')->download($disbursement->proof_path, $disbursement->proof_original_name ?? 'preuve');
            });
    }
}
