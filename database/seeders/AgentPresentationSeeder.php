<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\Commission;
use App\Models\Driver;
use App\Models\LeaveRequest;
use App\Models\Notification;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Données synthétiques pour présenter les écrans et parcours de l'espace agent.
 *
 * À lancer manuellement sur un environnement hors production :
 *
 *     SCENARIO_DRIVER=agent@exemple.bj php artisan db:seed --class=AgentPresentationSeeder
 *
 * N'efface et ne modifie aucune donnée existante. Les lignes ajoutées sont marquées
 * dans `special_requests` ou `source`, afin d'être repérables et de rendre le seeder
 * relançable sans créer de doublons.
 */
class AgentPresentationSeeder extends Seeder
{
    private const BOOKING_MARKER = '[PRESENTATION]';

    private const LEAVE_SOURCE_PREFIX = 'presentation:';

    public function run(): void
    {
        if (app()->isProduction() || app()->environment(['production', 'prod'])) {
            throw new RuntimeException('AgentPresentationSeeder est interdit en production.');
        }

        $driver = $this->resoudreAgent();
        $autreAgent = Driver::query()
            ->where('id', '!=', $driver->id)
            ->orderBy('id')
            ->first();

        if (! $autreAgent) {
            throw new RuntimeException('Il faut au moins deux agents en base pour présenter la visibilité des courses.');
        }

        $contrat = $driver->activeDriverContract;

        if (! $contrat) {
            throw new RuntimeException(
                "L'agent {$driver->id} n'a pas de contrat actif : les scénarios de pauses ne peuvent pas être créés."
            );
        }

        $this->creerMatriceDesCoursesDisponibles($driver);
        $this->creerCoursesAssigneesEtHistorique($driver);
        $this->creerScenariosDePause($driver, $contrat->id);
        $this->creerNotifications($driver);

        $this->command->info("Scénarios de présentation préparés pour l'agent {$driver->id}.");
        $this->command->line('Courses supplémentaires : '.Booking::query()
            ->where('special_requests', 'LIKE', self::BOOKING_MARKER.' '.$driver->id.' %')
            ->count());
        $this->command->line('Demandes de pause : '.LeaveRequest::query()
            ->where('driver_id', $driver->id)
            ->where('source', 'LIKE', self::LEAVE_SOURCE_PREFIX.$driver->id.':%')
            ->count());
        $this->command->line('Notifications : '.Notification::query()
            ->where('user_id', $driver->user_id)
            ->where('data->presentation_key', 'LIKE', self::LEAVE_SOURCE_PREFIX.$driver->id.':notification:%')
            ->count());
        $this->command->line('Aucune donnée existante n’a été supprimée ou modifiée.');
    }

    private function creerMatriceDesCoursesDisponibles(Driver $driver): void
    {
        $precedent = getenv('SCENARIO_DRIVER');
        putenv('SCENARIO_DRIVER='.$driver->id);

        try {
            $this->call(DriverScenarioSeeder::class);
        } finally {
            if ($precedent === false) {
                putenv('SCENARIO_DRIVER');
            } else {
                putenv('SCENARIO_DRIVER='.$precedent);
            }
        }
    }

    private function creerCoursesAssigneesEtHistorique(Driver $driver): void
    {
        $this->creerCourse($driver, 'confirmee', [
            'status' => 'confirmed',
            'pickup_date' => now()->addDay()->toDateString(),
        ]);
        $this->creerCourse($driver, 'en_cours', [
            'status' => 'in_progress',
            'pickup_date' => now()->toDateString(),
            'started_at' => now()->subMinutes(18),
        ]);
        $terminee = $this->creerCourse($driver, 'terminee', [
            'status' => 'completed',
            'pickup_date' => now()->toDateString(),
            'started_at' => now()->subMinutes(55),
            'completed_at' => now()->subMinutes(25),
            'commission' => 750,
            'driver_earning' => 4250,
        ]);
        Commission::firstOrCreate(
            ['booking_id' => $terminee->id],
            [
                'driver_id' => $driver->id,
                'amount' => $terminee->commission,
                'status' => 'active',
                'date' => $terminee->completed_at?->toDateString() ?? now()->toDateString(),
            ]
        );
        $this->creerCourse($driver, 'annulee', [
            'status' => 'cancelled',
            'pickup_date' => now()->subDays(2)->toDateString(),
            'cancelled_at' => now()->subDays(2),
            'cancellation_reason' => 'Scénario de présentation : client indisponible.',
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributs
     */
    private function creerCourse(Driver $driver, string $scenario, array $attributs): Booking
    {
        $marker = self::BOOKING_MARKER.' '.$driver->id.' '.$scenario;

        return Booking::firstOrCreate(['special_requests' => $marker], array_merge([
            'from_location' => 'Cadjehoun',
            'to_location' => 'Fidjrosse',
            'distance' => 5,
            'base_price' => 5000,
            'total_price' => 5000,
            'pickup_date' => now()->addDay()->toDateString(),
            'pickup_time' => '08:00',
            'phone' => '+22900000000',
            'user_id' => null,
            'client_name' => 'Client de présentation',
            'driver_id' => $driver->id,
            'status' => 'pending',
            'days' => 1,
            'remaining_days' => 1,
            'trip_type' => 'go',
            'round_trip' => false,
            'is_recurring' => false,
            'is_revoked' => false,
            'parent_booking_id' => null,
            'subscription_driver_id' => null,
            'commission' => 0,
            'driver_earning' => 0,
        ], $attributs));
    }

    private function creerScenariosDePause(Driver $driver, string $contratId): void
    {
        $debutHistorique = now()->subWeeks(2)->startOfDay();
        $finHistorique = LeaveRequest::addBusinessDays($debutHistorique, 2);

        // Ces statuts remplissent les différentes listes de l'écran : ils illustrent
        // des états indépendants, pas une chronologie métier d'une même demande.
        $scenarios = [
            'pending' => [
                'start_date' => now()->addDays(4)->toDateString(),
                'requested_days' => 2,
            ],
            'ongoing' => [
                'start_date' => now()->subDays(2)->toDateString(),
                'requested_days' => 5,
            ],
            'completed' => [
                'start_date' => $debutHistorique->toDateString(),
                'requested_days' => 3,
                'end_date' => $finHistorique->toDateString(),
                'effective_days' => 2,
            ],
            'rejected' => [
                'start_date' => now()->addDays(10)->toDateString(),
                'requested_days' => 2,
                'rejection_reason' => 'Scénario de présentation : demande refusée.',
            ],
        ];

        foreach ($scenarios as $status => $attributes) {
            LeaveRequest::firstOrCreate(
                [
                    'driver_id' => $driver->id,
                    'source' => self::LEAVE_SOURCE_PREFIX.$driver->id.':'.$status,
                ],
                array_merge([
                    'driver_contract_id' => $contratId,
                    'status' => $status,
                ], $attributes)
            );
        }
    }

    private function creerNotifications(Driver $driver): void
    {
        $user = $driver->user;

        if (! $user) {
            throw new RuntimeException(
                "L'agent {$driver->id} n'a pas de compte utilisateur : ses notifications ne peuvent pas être créées."
            );
        }

        foreach ([
            'non_lue' => [
                'title' => '[Démo] Une course vient d’être terminée',
                'message' => 'Le parcours de présentation des courses est prêt à être consulté.',
                'type' => 'success',
                'is_read' => false,
            ],
            'lue' => [
                'title' => '[Démo] Votre demande de pause a été reçue',
                'message' => 'Cette notification lue illustre le filtre et les actions de la liste.',
                'type' => 'info',
                'is_read' => true,
            ],
        ] as $etat => $attributes) {
            $key = self::LEAVE_SOURCE_PREFIX.$driver->id.':notification:'.$etat;
            $existe = Notification::query()
                ->where('user_id', $user->id)
                ->where('data->presentation_key', $key)
                ->exists();

            if ($existe) {
                continue;
            }

            Notification::create(array_merge($attributes, [
                'user_id' => $user->id,
                'data' => ['presentation_key' => $key, 'kind' => 'presentation'],
            ]));
        }
    }

    private function resoudreAgent(): Driver
    {
        $recherche = env('SCENARIO_DRIVER') ?: env('SCENARIO_DRIVER_ID');

        if ($recherche) {
            $driver = $this->chercher($recherche);

            if (! $driver) {
                throw new RuntimeException("Aucun agent ne correspond à « {$recherche} ».");
            }

            return $driver;
        }

        $agents = Driver::with('user')->orderBy('id')->get();

        if ($agents->isEmpty()) {
            throw new RuntimeException('Aucun agent en base. Créez-en un avant de lancer ce seeder.');
        }

        $this->command->info('Agents disponibles :');
        foreach ($agents as $agent) {
            $this->command->line(sprintf(
                '  %s  %-30s %s',
                $agent->id,
                $agent->user?->name ?? '(sans nom)',
                $agent->user?->email ?? ''
            ));
        }

        $choix = $this->command->ask('Quel agent utiliser ? (UUID, e-mail ou nom)');
        $driver = $choix ? $this->chercher($choix) : null;

        if (! $driver) {
            throw new RuntimeException(
                'Agent non sélectionné. Relancez avec SCENARIO_DRIVER=<UUID, e-mail ou nom>.'
            );
        }

        return $driver;
    }

    private function chercher(string $valeur): ?Driver
    {
        return Driver::query()
            ->when(Str::isUuid($valeur), fn ($query) => $query->where('id', $valeur))
            ->orWhereHas('user', fn ($query) => $query
                ->where('email', $valeur)
                ->orWhere('name', $valeur))
            ->first();
    }
}
