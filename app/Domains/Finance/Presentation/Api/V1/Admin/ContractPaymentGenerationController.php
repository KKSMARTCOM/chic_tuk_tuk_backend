<?php

namespace App\Domains\Finance\Presentation\Api\V1\Admin;

use App\Domains\Finance\Application\Actions\GenerateDriverContractPayments;
use App\Domains\Finance\Application\Actions\PlanDriverContractPayments;
use App\Domains\Finance\Application\Data\ContractPaymentGenerationData;
use App\Domains\Finance\Application\Data\ContractPaymentPeriodData;
use App\Domains\Finance\Application\Data\ContractPaymentPreviewData;
use App\Domains\Finance\Application\Data\GenerateContractPaymentsData;
use App\Models\DriverContract;
use App\Shared\Http\GuardsInternalFailures;
use Carbon\Carbon;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;

/** Générer les paiements d'une période pour un contrat agent, en cours ou terminé (2026-10-01). */
#[Group('Finance — Admin')]
final class ContractPaymentGenerationController
{
    use GuardsInternalFailures;

    public function preview(Request $request, string $id, ContractPaymentPeriodData $data, PlanDriverContractPayments $plan): ContractPaymentPreviewData
    {
        return $this->guard($request, 'l\'aperçu de la génération', 'L\'aperçu n\'a pas pu être calculé. Réessayez.', 'CONTRACT_PAYMENTS_PREVIEW_FAILED',
            function () use ($id, $data, $plan) {
                $contract = DriverContract::with('vehicleContract')->findOrFail($id);

                return ContractPaymentPreviewData::fromPlan($contract, $plan($contract, Carbon::parse($data->from), Carbon::parse($data->to)));
            });
    }

    public function generate(Request $request, string $id, GenerateContractPaymentsData $data, GenerateDriverContractPayments $generate): ContractPaymentGenerationData
    {
        return $this->guard($request, 'la génération des paiements', 'Les paiements n\'ont pas pu être générés. Réessayez.', 'CONTRACT_PAYMENTS_GENERATE_FAILED',
            function () use ($id, $data, $generate) {
                $from = Carbon::parse($data->from);
                $to = Carbon::parse($data->to);
                $note = 'Paiement généré — période du '.$from->format('d/m/Y').' au '.$to->format('d/m/Y');

                return $generate(DriverContract::findOrFail($id), $from, $to, $data->regenerateCancelled, $note, $data->expected);
            });
    }
}
