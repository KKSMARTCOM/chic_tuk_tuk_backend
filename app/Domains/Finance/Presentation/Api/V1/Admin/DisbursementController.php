<?php

namespace App\Domains\Finance\Presentation\Api\V1\Admin;

use App\Domains\Finance\Application\Actions\CancelDisbursement;
use App\Domains\Finance\Application\Actions\ListDisbursableContracts;
use App\Domains\Finance\Application\Actions\RecordDisbursement;
use App\Domains\Finance\Application\Actions\UpdateDisbursement;
use App\Domains\Finance\Application\Data\AdminDisbursementsData;
use App\Domains\Finance\Application\Data\DisbursableContractsData;
use App\Domains\Finance\Application\Journal\FinanceJournal;
use App\Domains\Finance\Application\Notifications\FinanceNotifications;
use App\Domains\Finance\Domain\Models\OwnerDisbursement;
use App\Domains\Fleet\Application\Actions\AttachPreparationProof;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Shared\Http\ApiDocs\BodyFromRules;
use App\Shared\Http\ApiDocs\FileResponse;
use App\Shared\Http\GuardsInternalFailures;
use App\Shared\Support\BeninDate;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Les versements au propriétaire, côté administration (2026-10-22). Le contrôleur trace et
 * notifie, d'après ce que rendent les actions.
 */
#[Group('Finance — Admin')]
final class DisbursementController
{
    use GuardsInternalFailures;

    private const FAILED = 'Le versement n\'a pas pu être enregistré. Réessayez.';

    public function __construct(
        private readonly FinanceJournal $journal,
        private readonly FinanceNotifications $notifier,
    ) {}

    /**
     * Les versements faits au propriétaire d'un contrat.
     *
     * Avec le résumé : cumul du revenu net (soldes dus des fiches validées), revenu versé, et dû —
     * la différence, négative si une fiche a été annulée après des versements. `paid_on` est un
     * jour du Bénin, sans heure.
     *
     * `404` : contrat introuvable.
     */
    public function index(Request $request, string $contractId): AdminDisbursementsData
    {
        return $this->guard($request, 'la lecture des versements', self::FAILED, 'ADMIN_DISBURSEMENT_FAILED',
            fn () => AdminDisbursementsData::forContract(VehicleContract::findOrFail($contractId)));
    }

    /**
     * Les contrats auxquels un versement peut être fait.
     *
     * Ceux qui ont au moins une fiche validée, avec propriétaire, immatriculation et dû.
     */
    public function contracts(Request $request, ListDisbursableContracts $list): DisbursableContractsData
    {
        return $this->guard($request, 'la lecture des contrats à verser', self::FAILED, 'ADMIN_DISBURSEMENT_FAILED',
            fn () => $list());
    }

    /**
     * Enregistrer un versement au propriétaire.
     *
     * Corps en `multipart/form-data` : la preuve (`proof`, PDF ou image, 10 Mo au plus) est un
     * fichier. `paid_on` est un jour du Bénin, jamais dans le futur ni avant le début du contrat.
     * Le propriétaire est prévenu, et reçoit un e-mail avec la preuve, si le versement est daté du
     * jour de la mise en service des notifications ou après, et si les fiches lui sont visibles.
     *
     * `404` : contrat introuvable.
     * `422 DISBURSEMENT_EXCEEDS_OUTSTANDING` : le montant dépasse le dû, rendu dans `outstanding`.
     */
    #[BodyFromRules(rulesMethod: 'rules', mediaType: 'multipart/form-data')]
    public function store(Request $request, string $contractId, RecordDisbursement $record): AdminDisbursementsData
    {
        return $this->guard($request, 'l\'enregistrement d\'un versement', self::FAILED, 'ADMIN_DISBURSEMENT_FAILED', function () use ($request, $contractId, $record) {
            $contract = VehicleContract::with('vehicle')->findOrFail($contractId);
            $data = Validator::make($request->all(), self::rules($contract), self::MESSAGES)->validate();
            $disbursement = $record($contract, $data, $request->file('proof'), $request->user());
            $this->journal->disbursementRecorded($disbursement);
            // Après la transaction de l'action : une notification ne fait jamais échouer l'écriture.
            $this->notifier->disbursementRecorded($disbursement);

            return AdminDisbursementsData::forContract($contract);
        });
    }

    /**
     * Corriger un versement.
     *
     * Corps en `multipart/form-data`, tous les champs facultatifs ; `remove_proof=1` retire la preuve
     * (`1` ou `0`, pas `true`).
     * Un client qui ne sait pas envoyer de multipart en PATCH envoie un POST avec `_method=PATCH`.
     * Aucune notification.
     *
     * `409 DISBURSEMENT_CANCELLED` : un versement annulé ne se corrige plus.
     * `422 DISBURSEMENT_EXCEEDS_OUTSTANDING` : le montant dépasse le dû plus l'ancien montant.
     */
    #[BodyFromRules(rulesMethod: 'updateRules', mediaType: 'multipart/form-data')]
    public function update(Request $request, string $id, UpdateDisbursement $update): AdminDisbursementsData
    {
        return $this->guard($request, 'la correction d\'un versement', self::FAILED, 'ADMIN_DISBURSEMENT_FAILED', function () use ($request, $id, $update) {
            $disbursement = OwnerDisbursement::with('contract')->findOrFail($id);
            UpdateDisbursement::assertRecorded($disbursement);
            $data = Validator::make($request->all(), self::updateRules($disbursement->contract), self::MESSAGES)->validate();
            $changes = $update($disbursement, $data, $request->file('proof'), (bool) ($data['remove_proof'] ?? false), $request->user());
            if ($changes !== []) {
                $this->journal->disbursementUpdated($disbursement->refresh(), $changes);
            }

            return AdminDisbursementsData::forContract($disbursement->contract);
        });
    }

    /**
     * Annuler un versement, avec un motif.
     *
     * Il reste visible et ne compte plus dans le revenu versé ; un versement ne se supprime jamais.
     * Aucune notification.
     *
     * `409 DISBURSEMENT_CANCELLED` : déjà annulé.
     */
    #[BodyFromRules(rulesMethod: 'cancelRules')]
    public function cancel(Request $request, string $id, CancelDisbursement $cancel): AdminDisbursementsData
    {
        return $this->guard($request, 'l\'annulation d\'un versement', self::FAILED, 'ADMIN_DISBURSEMENT_FAILED', function () use ($request, $id, $cancel) {
            $disbursement = OwnerDisbursement::with('contract')->findOrFail($id);
            $data = Validator::make($request->all(), self::cancelRules(), self::CANCEL_MESSAGES)->validate();
            $this->journal->disbursementCancelled($cancel($disbursement, $data['reason'], $request->user()));

            return AdminDisbursementsData::forContract($disbursement->contract);
        });
    }

    /**
     * La preuve d'un versement.
     *
     * `404` : versement introuvable, sans preuve, ou fichier disparu.
     */
    #[FileResponse]
    public function proof(Request $request, string $id): StreamedResponse
    {
        return $this->guard($request, 'le téléchargement de la preuve d\'un versement', self::FAILED, 'ADMIN_DISBURSEMENT_FAILED', function () use ($id) {
            $disbursement = OwnerDisbursement::findOrFail($id);
            if (! $disbursement->proof_path || ! Storage::disk('local')->exists($disbursement->proof_path)) {
                throw (new ModelNotFoundException)->setModel(OwnerDisbursement::class);
            }

            return Storage::disk('local')->download($disbursement->proof_path, $disbursement->proof_original_name ?? 'preuve');
        });
    }

    /**
     * Les règles d'un versement, lues aussi par la doc ; `sometimes` pour une correction. Sans
     * contrat (la doc), sans la borne du début du contrat.
     *
     * @return array<string, mixed>
     */
    public static function rules(?VehicleContract $contract = null, bool $partial = false): array
    {
        $required = $partial ? ['sometimes', 'required'] : ['required'];

        return [
            'paid_on' => [...$required, 'date_format:Y-m-d', 'before_or_equal:'.BeninDate::today(),
                ...($contract?->start_date ? ['after_or_equal:'.$contract->start_date->toDateString()] : [])],
            'amount' => [...$required, 'numeric', 'gt:0', 'decimal:0,2'],
            'method' => [...$required, Rule::in(['mobile_money', 'bank_transfer'])],
            'reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'proof' => ['sometimes', 'nullable', 'file', 'max:'.AttachPreparationProof::MAX_KILOBYTES, 'mimetypes:'.implode(',', AttachPreparationProof::MIME_TYPES)],
        ];
    }

    /** @return array<string, mixed> les règles d'une correction : tout est facultatif */
    public static function updateRules(?VehicleContract $contract = null): array
    {
        return [...self::rules($contract, partial: true), 'remove_proof' => ['sometimes', 'boolean']];
    }

    /** @return array<string, mixed> */
    public static function cancelRules(): array
    {
        return ['reason' => ['required', 'string', 'max:1000']];
    }

    private const CANCEL_MESSAGES = [
        'reason.required' => 'Le motif de l\'annulation est obligatoire.',
        'reason.max' => 'Le motif ne dépasse pas 1 000 caractères.',
    ];

    private const MESSAGES = [
        'paid_on.required' => 'La date du versement est obligatoire.',
        'paid_on.date_format' => 'La date n\'est pas valide.',
        'paid_on.before_or_equal' => 'La date ne peut pas être dans le futur.',
        'paid_on.after_or_equal' => 'La date ne peut pas précéder le début du contrat.',
        'amount.required' => 'Le montant est obligatoire.',
        'amount.gt' => 'Le montant doit être supérieur à 0.',
        'amount.numeric' => 'Le montant n\'est pas valide.',
        'amount.decimal' => 'Le montant a deux décimales au plus.',
        'method.required' => 'Choisissez le moyen du versement.',
        'method.in' => 'Le moyen doit être Mobile Money ou virement.',
        'reference.max' => 'La référence ne dépasse pas 100 caractères.',
        'note.max' => 'La note ne dépasse pas 1 000 caractères.',
        'proof.max' => 'Le fichier dépasse 10 Mo.',
        'proof.mimetypes' => 'Le fichier doit être un PDF ou une image (JPG, PNG, WEBP).',
    ];
}
