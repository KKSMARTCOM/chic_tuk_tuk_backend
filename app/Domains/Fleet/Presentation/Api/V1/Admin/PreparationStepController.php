<?php

namespace App\Domains\Fleet\Presentation\Api\V1\Admin;

use App\Domains\Fleet\Application\Actions\AddPreparationStep;
use App\Domains\Fleet\Application\Actions\AttachPreparationProof;
use App\Domains\Fleet\Application\Actions\FindPreparationProof;
use App\Domains\Fleet\Application\Actions\RemovePreparationProof;
use App\Domains\Fleet\Application\Actions\RemovePreparationStep;
use App\Domains\Fleet\Application\Actions\UpdatePreparationStep;
use App\Domains\Fleet\Application\Data\AdminPreparationData;
use App\Domains\Fleet\Application\Journal\FleetJournal;
use App\Domains\Fleet\Application\Notifications\FleetNotifications;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehicleContractPreparationStep;
use App\Shared\Http\ApiDocs\BodyFromRules;
use App\Shared\Http\ApiDocs\FileResponse;
use App\Shared\Http\GuardsInternalFailures;
use App\Shared\Support\BeninDate;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

/**
 * Les gestes de l'admin sur les étapes de préparation d'un contrat (2026-10-20).
 * Le contrôleur trace et notifie, d'après ce que rendent les actions.
 */
#[Group('Fleet — Admin')]
final class PreparationStepController
{
    use GuardsInternalFailures;

    private const MESSAGE = 'L\'étape de préparation n\'a pas pu être enregistrée. Réessayez.';

    private const CODE = 'PREPARATION_STEP_FAILED';

    private const MESSAGES = [
        'label.required' => 'Le libellé de l\'étape est obligatoire.',
        'label.max' => 'Le libellé ne dépasse pas 120 caractères.',
        'done_on.date_format' => 'La date n\'est pas valide.',
        'done_on.before_or_equal' => 'La date ne peut pas être dans le futur.',
        'file.required' => 'Choisissez un fichier.',
        'file.max' => 'Le fichier dépasse 10 Mo.',
        'file.mimetypes' => 'Le fichier doit être un PDF ou une image (JPG, PNG, WEBP).',
    ];

    public function __construct(
        private readonly FleetJournal $journal,
        private readonly FleetNotifications $notifications,
    ) {}

    /**
     * Ajoute une étape à la préparation d'un contrat en attente. Renvoie la préparation entière.
     *
     * Refus : `409 PREPARATION_LOCKED` quand le contrat n'est plus en attente : la mise en service fige la préparation.
     */
    #[BodyFromRules(rulesMethod: 'storeRules')]
    public function store(Request $request, string $contractId, AddPreparationStep $add): AdminPreparationData
    {
        return $this->guard($request, 'l\'ajout d\'une étape de préparation', self::MESSAGE, self::CODE, function () use ($request, $contractId, $add) {
            $contract = VehicleContract::findOrFail($contractId);
            $data = Validator::make($request->all(), self::storeRules(), self::MESSAGES)->validate();
            $step = $add($contract, $data['label']);
            $this->journal->preparationStepAdded($step);

            return AdminPreparationData::forContract($contract);
        });
    }

    /**
     * Coche, décoche, date de nouveau ou renomme une étape. Renvoie la préparation entière.
     *
     * `done_on` est un jour du Bénin, jamais futur ; `null` décoche l'étape, et sa preuve part
     * avec. Le propriétaire est prévenu au seul passage de « à faire » à « faite ». L'arrivée du
     * premier agent se coche d'elle-même au démarrage de son contrat : la toucher est un `422`.
     *
     * Refus : `409 PREPARATION_LOCKED` quand le contrat n'est plus en attente : la mise en service fige la préparation.
     */
    #[BodyFromRules(rulesMethod: 'updateRules')]
    public function update(Request $request, string $contractId, string $stepId, UpdatePreparationStep $update): AdminPreparationData
    {
        return $this->guard($request, 'la modification d\'une étape de préparation', self::MESSAGE, self::CODE, function () use ($request, $contractId, $stepId, $update) {
            [$contract, $step] = $this->resolve($contractId, $stepId);
            $data = Validator::make($request->all(), self::updateRules(), self::MESSAGES)->validate();
            $changes = $update($contract, $step, $data, $request->user());

            $step->refresh()->load('vehicleContract.vehicle.owner');
            if ($changes['renamed'] !== null) {
                $this->journal->preparationStepRenamed($step, $changes['renamed']);
            }
            if ($changes['done']) {
                $this->journal->preparationStepDone($step);
                $this->notifications->preparationStepDone($step);
            }
            if ($changes['redated']) {
                $this->journal->preparationStepRedated($step);
            }
            if ($changes['undone']) {
                $this->journal->preparationStepUndone($step);
            }

            return AdminPreparationData::forContract($contract);
        });
    }

    /**
     * Retire une étape. Renvoie la préparation entière.
     *
     * Une étape faite se décoche d'abord (`422` sur `step`) ; l'arrivée du premier agent ne se
     * retire pas.
     *
     * Refus : `409 PREPARATION_LOCKED` quand le contrat n'est plus en attente : la mise en service fige la préparation.
     */
    public function destroy(Request $request, string $contractId, string $stepId, RemovePreparationStep $remove): AdminPreparationData
    {
        return $this->guard($request, 'le retrait d\'une étape de préparation', self::MESSAGE, self::CODE, function () use ($contractId, $stepId, $remove) {
            [$contract, $step] = $this->resolve($contractId, $stepId);
            $remove($contract, $step);
            $this->journal->preparationStepRemoved($contract, $step->label);

            return AdminPreparationData::forContract($contract);
        });
    }

    /**
     * Joint la preuve d'une étape : un PDF ou une image (JPG, PNG, WEBP) de 10 Mo au plus.
     *
     * Le corps part en `multipart/form-data`, champ `file`. Une nouvelle preuve remplace
     * l'ancienne. Renvoie la préparation entière.
     *
     * Refus : `409 PREPARATION_LOCKED` quand le contrat n'est plus en attente : la mise en service fige la préparation ;
     * `422` sur `file` pour l'étape « arrivée du premier agent », qui ne prend pas de preuve.
     */
    #[BodyFromRules(rulesMethod: 'proofRules', mediaType: 'multipart/form-data')]
    public function attachProof(Request $request, string $contractId, string $stepId, AttachPreparationProof $attach): AdminPreparationData
    {
        return $this->guard($request, 'l\'envoi de la preuve d\'une étape', self::MESSAGE, self::CODE, function () use ($request, $contractId, $stepId, $attach) {
            [$contract, $step] = $this->resolve($contractId, $stepId);
            $data = Validator::make($request->all(), self::proofRules(), self::MESSAGES)->validate();
            $attach($contract, $step, $data['file']);
            $this->journal->preparationProofAttached($step->refresh());

            return AdminPreparationData::forContract($contract);
        });
    }

    /**
     * Retire la preuve d'une étape. Renvoie la préparation entière.
     *
     * Refus : `409 PREPARATION_LOCKED` quand le contrat n'est plus en attente : la mise en service fige la préparation.
     */
    public function removeProof(Request $request, string $contractId, string $stepId, RemovePreparationProof $remove): AdminPreparationData
    {
        return $this->guard($request, 'le retrait de la preuve d\'une étape', self::MESSAGE, self::CODE, function () use ($contractId, $stepId, $remove) {
            [$contract, $step] = $this->resolve($contractId, $stepId);
            if ($remove($contract, $step)) {
                $this->journal->preparationProofRemoved($step->refresh());
            }

            return AdminPreparationData::forContract($contract);
        });
    }

    /**
     * Télécharge la preuve d'une étape, sous son nom d'origine.
     *
     * `404` quand l'étape n'a pas de preuve, ou n'appartient pas à ce contrat.
     */
    #[FileResponse]
    public function proof(Request $request, string $contractId, string $stepId, FindPreparationProof $find): Response
    {
        return $this->guard($request, 'le téléchargement de la preuve d\'une étape', self::MESSAGE, self::CODE, function () use ($contractId, $stepId, $find) {
            [, $step] = $this->resolve($contractId, $stepId);
            $step = $find($step);

            return Storage::disk('local')->download($step->proof_path, $step->proof_original_name ?? 'preuve');
        });
    }

    /** @return array<string, list<string>> */
    public static function storeRules(): array
    {
        return ['label' => ['required', 'string', 'max:120']];
    }

    /** @return array<string, list<string>> la borne « pas dans le futur » est le jour du Bénin, lu à l'appel */
    public static function updateRules(): array
    {
        return [
            'label' => ['sometimes', 'required', 'string', 'max:120'],
            'done_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:'.BeninDate::today()],
        ];
    }

    /** @return array<string, list<string>> */
    public static function proofRules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.AttachPreparationProof::MAX_KILOBYTES, 'mimetypes:'.implode(',', AttachPreparationProof::MIME_TYPES)],
        ];
    }

    /** @return array{0: VehicleContract, 1: VehicleContractPreparationStep} — 404 sur l'étape d'un autre contrat */
    private function resolve(string $contractId, string $stepId): array
    {
        $contract = VehicleContract::findOrFail($contractId);
        $step = VehicleContractPreparationStep::where('vehicle_contract_id', $contract->id)->findOrFail($stepId);

        return [$contract, $step];
    }
}
