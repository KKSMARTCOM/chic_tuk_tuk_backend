<?php

namespace App\Domains\Fleet\Presentation\Api\V1\Owner;

use App\Domains\Finance\Application\Actions\BuildMonthlyPayoutRecap;
use App\Domains\Finance\Application\Actions\ListOwnerVehiclePayments;
use App\Domains\Finance\Application\Data\MonthlyPayoutData;
use App\Domains\Finance\Application\Data\OwnerPaymentListPageData;
use App\Domains\Fleet\Application\Actions\FindOwnedVehicle;
use App\Domains\Fleet\Application\Actions\FindOwnerPreparationProof;
use App\Domains\Fleet\Application\Actions\ListOwnerVehicles;
use App\Domains\Fleet\Application\Actions\ShowOwnerVehicle;
use App\Domains\Fleet\Application\Actions\ShowOwnerVehiclePauses;
use App\Domains\Fleet\Application\Data\OwnerVehicleDetailData;
use App\Domains\Fleet\Application\Data\OwnerVehiclePausesData;
use App\Domains\Fleet\Application\Data\OwnerVehicleSummaryData;
use App\Shared\Http\ApiDocs\FileResponse;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Les lectures de l'espace propriétaire.
 *
 * ⚠️ Tout identifiant de véhicule passe par `FindOwnedVehicle` : le véhicule d'autrui est
 * introuvable (404), jamais interdit.
 */
#[Group('Fleet — Propriétaire')]
final class VehicleController
{
    use GuardsInternalFailures;

    /** @return list<OwnerVehicleSummaryData> */
    public function index(Request $request, ListOwnerVehicles $list): array
    {
        return $this->guard($request, 'la lecture des véhicules du propriétaire',
            'Vos véhicules n\'ont pas pu être chargés. Réessayez.', 'OWNER_VEHICLES_READ_FAILED',
            fn () => $list($request->user()->id)->all());
    }

    /**
     * La preuve d'une étape, tant que le véhicule est en préparation (2026-10-20).
     * Après la mise en service, la frise a disparu : 404, comme le véhicule d'autrui.
     */
    #[FileResponse]
    public function preparationProof(Request $request, string $id, string $stepId, FindOwnerPreparationProof $find): Response
    {
        return $this->guard($request, 'le téléchargement d\'une preuve de préparation',
            'La preuve n\'a pas pu être téléchargée. Réessayez.', 'OWNER_PREPARATION_PROOF_FAILED',
            function () use ($request, $id, $stepId, $find) {
                $step = $find($request->user()->id, $id, $stepId);

                return Storage::disk('local')->download($step->proof_path, $step->proof_original_name ?? 'preuve');
            }, $this->context($request, $id));
    }

    public function show(Request $request, string $id, ShowOwnerVehicle $show): OwnerVehicleDetailData
    {
        return $this->guard($request, 'la lecture d\'un véhicule du propriétaire',
            'Ce véhicule n\'a pas pu être chargé. Réessayez.', 'OWNER_VEHICLE_READ_FAILED',
            fn () => $show($request->user()->id, $id), $this->context($request, $id));
    }

    public function pauses(Request $request, string $id, ShowOwnerVehiclePauses $show): OwnerVehiclePausesData
    {
        return $this->guard($request, 'la lecture des pauses d\'un véhicule',
            'Les pauses de ce véhicule n\'ont pas pu être chargées. Réessayez.', 'OWNER_PAUSES_READ_FAILED',
            fn () => $show($request->user()->id, $id), $this->context($request, $id));
    }

    /** @return list<MonthlyPayoutData> */
    public function payments(Request $request, string $id, FindOwnedVehicle $owned, BuildMonthlyPayoutRecap $recap): array
    {
        return $this->guard($request, 'le calcul du récapitulatif mensuel',
            'Le récapitulatif de ce véhicule n\'a pas pu être chargé. Réessayez.', 'OWNER_PAYMENTS_READ_FAILED',
            function () use ($request, $id, $owned, $recap) {
                $vehicle = $owned($request->user()->id, $id);
                // Soldé : le récapitulatif s'arrête à la date de fin, il ne disparaît pas (2026-10-12).
                $contract = $vehicle->activeVehicleContract
                    ?? ($vehicle->liveVehicleContract === null ? $vehicle->settledVehicleContract : null);

                // Pas de contrat actif : pas de récapitulatif. Un tableau vide, pas un 404 —
                // le véhicule existe, c'est son contrat qui manque.
                return $contract ? $recap($contract)->all() : [];
            }, $this->context($request, $id));
    }

    /** Les paiements du véhicule un par un, filtrés et paginés (2026-10-07). */
    public function paymentList(Request $request, string $id, FindOwnedVehicle $owned, ListOwnerVehiclePayments $list): OwnerPaymentListPageData
    {
        return $this->guard($request, 'la lecture des paiements d\'un véhicule',
            'Les paiements de ce véhicule n\'ont pas pu être chargés. Réessayez.', 'OWNER_PAYMENT_LIST_READ_FAILED',
            fn () => $list($owned($request->user()->id, $id), $request->user()->id, $request->query()),
            $this->context($request, $id));
    }

    /** @return array{user_id: ?string, vehicle_id: string} */
    private function context(Request $request, string $id): array
    {
        return ['user_id' => $request->user()?->id, 'vehicle_id' => $id];
    }
}
