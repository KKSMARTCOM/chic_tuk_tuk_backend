<?php

namespace App\Domains\Workforce\Application\Actions;

use App\Domains\Workforce\Application\Data\UpdateDriverData;
use App\Domains\Workforce\Domain\Rules\VehicleAssignmentRules;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Shared\Http\ApiException;
use App\Shared\Support\BeninDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Modifier un agent — ex-Admin\DriverController::update().
 *
 * ⚠️ Porte deux vérifications que `UpdateDriverData::rules()` ne peut PAS exprimer,
 * faute de connaître l'agent visé avant que la route ne le charge :
 *
 *  1. l'unicité de l'email et du téléphone, qui doit s'EXCLURE elle-même (l'agent garde
 *     forcément son propre email) ;
 *  2. les champs de contrat ne sont requis que si l'agent n'a PAS de contrat actif et que
 *     l'administrateur a choisi d'en créer un (`existing` ou `renewal`) ; `none` enregistre
 *     les informations seules (2026-12-10).
 */
final class UpdateDriver
{
    public function __construct(
        private readonly CreateRenewalContract $createRenewalContract,
        private readonly CreateProvisionalDriverContract $createProvisional,
        private readonly SyncDriverAvailability $syncAvailability,
    ) {}

    public function __invoke(Driver $driver, UpdateDriverData $data): User
    {
        $hasActiveContract = $driver->activeDriverContract !== null;
        $createsContract = ! $hasActiveContract && $data->ownerMode !== 'none';
        $payload = $data->toServicePayload();

        $rules = [
            'email' => ['nullable', 'email', Rule::unique('users', 'email')->where('profil', 'driver')->ignore($driver->user_id)],
            'phone' => ['required', 'string', Rule::unique('users', 'phone')->where('profil', 'driver')->ignore($driver->user_id)],
        ];

        if (! $hasActiveContract && ! $createsContract) {
            // Sans contrat : l'ID agent s'enregistre quand même, il reste unique.
            $rules['agent_id'] = ['nullable', 'string', 'max:255', Rule::unique('drivers', 'agent_id')->ignore($driver->id)];
        }

        if ($createsContract) {
            $rules = array_merge($rules, $data->ownerMode === 'renewal'
                ? [
                    'renewal_owner_id' => ['required', 'exists:users,id'],
                    'renewal_vehicle_id' => ['required', 'exists:vehicles,id'],
                    'renewal_contract_months' => ['required', 'integer', 'min:1'],
                    'renewal_start_date' => ['required', 'date', 'after_or_equal:'.BeninDate::today()],
                    'renewal_agent_id' => ['nullable', 'string', 'max:255', Rule::unique('drivers', 'agent_id')->ignore($driver->id)],
                ]
                : [
                    'owner_id' => ['required', 'exists:users,id'],
                    'vehicle_id' => ['required', 'exists:vehicles,id'],
                    'existing_contract_months' => ['required', 'integer', 'in:24,30,36'],
                    // Date de début PROVISOIRE (2026-12-09) : aujourd'hui au plus tôt, au Bénin.
                    'existing_start_date' => ['required', 'date', 'after_or_equal:'.BeninDate::today()],
                    // Absente du Blade, qui ne la vérifiait qu'en renewal : sans elle, deux
                    // agents pouvaient partager un ID, la colonne n'ayant pas d'index unique.
                    'agent_id' => ['nullable', 'string', 'max:255', Rule::unique('drivers', 'agent_id')->ignore($driver->id)],
                ]);
        }

        Validator::make($payload, $rules, [
            'email.unique' => 'Cet email est déjà utilisé.',
            'phone.required' => 'Le téléphone est requis.',
            'phone.unique' => 'Ce numéro de téléphone est déjà utilisé.',
            'owner_id.required' => 'Le propriétaire est requis.',
            'vehicle_id.required' => 'Le véhicule est requis.',
            'existing_contract_months.required' => 'La durée du contrat est requise.',
            'existing_start_date.required' => 'La date de début est requise.',
            'existing_start_date.after_or_equal' => 'La date de début prévue ne peut pas être passée.',
            'renewal_start_date.after_or_equal' => 'La date de début prévue ne peut pas être passée.',
            'renewal_owner_id.required' => 'Le propriétaire est requis.',
            'renewal_vehicle_id.required' => 'Le véhicule est requis.',
            'renewal_contract_months.required' => 'La durée du contrat est requise.',
            'renewal_start_date.required' => 'La date de début est requise.',
            'agent_id.unique' => 'Cet ID agent est déjà utilisé.',
            'renewal_agent_id.unique' => 'Cet ID agent est déjà utilisé.',
        ])->validate();

        try {
            return $this->updateDriver($driver->user_id, array_merge($payload, [
                '_owner_mode' => $data->ownerMode,
                '_creates_contract' => $createsContract,
            ]));
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new ApiException(422, 'DRIVER_UPDATE_FAILED', $e->getMessage());
        }
    }

    private function updateDriver(string $driverId, array $data): User
    {
        return DB::transaction(function () use ($driverId, $data) {

            $user = User::findOrFail($driverId);

            // 1. Mettre à jour les infos du User
            $user->update([
                'name' => $data['name'],
                'email' => $data['email'] ?? $user->email,
                'phone' => $data['phone'],
                'adresse' => $data['adresse'] ?? $user->adresse,
            ]);

            // 2. Mettre à jour le profil Driver
            if ($user->driver) {
                $user->driver->update([
                    'license_number' => $data['license_number'] ?? $user->driver->license_number,
                    'agent_code' => $data['agent_code'] ?? $data['renewal_agent_code'] ?? $user->driver->agent_code,
                    'agent_id' => $data['agent_id'] ?? $data['renewal_agent_id'] ?? $user->driver->agent_id,
                ]);
            }

            // 3. Pas de contrat actif et un contrat demandé (`existing` ou `renewal`) → le créer
            if ($data['_creates_contract'] ?? false) {

                $mode = $data['_owner_mode'] ?? 'existing';

                if ($mode === 'renewal') {
                    // Réutilise exactement la même logique que pour la création
                    ($this->createRenewalContract)($user->driver, $data);
                } elseif ($mode === 'existing') {
                    $vehicle = Vehicle::findOrFail($data['vehicle_id']);

                    if ($vehicle->owner_id !== $data['owner_id']) {
                        throw new \Exception('Ce véhicule n\'appartient pas au propriétaire sélectionné.');
                    }

                    VehicleAssignmentRules::assertAssignable($vehicle);
                    VehicleAssignmentRules::assertNotAwaitingRenewal($vehicle);
                    VehicleAssignmentRules::assertAccountOpen($user->driver);

                    $vehicleContract = $vehicle->liveVehicleContract;
                    if (! $vehicleContract) {
                        throw new \Exception('Le véhicule sélectionné n\'a pas de contrat propriétaire actif ou en attente.');
                    }

                    // Date de début PROVISOIRE (2026-12-09) : rien ne bouge avant le début effectif.
                    ($this->createProvisional)(
                        $user->driver,
                        $vehicle,
                        $vehicleContract,
                        $data['existing_start_date'],
                        (int) $data['existing_contract_months'],
                    );

                    // Un ancien agent rouvert, ou un agent interne passé sous contrat : la
                    // fin de son affectation l'avait rendu indisponible (2026-10-21).
                    ($this->syncAvailability)($user->driver->refresh());
                }
                // Le mode « new » du Blade (propriétaire et véhicule créés à la volée) a été
                // retiré le 2026-10-07 : l'API ne l'accepte pas (`in:existing,renewal`), et il
                // créait un propriétaire au profil `client` et un contrat sans durée, sans
                // montant journalier ni charges.
            }

            return $user->load('driver');
        });
    }
}
