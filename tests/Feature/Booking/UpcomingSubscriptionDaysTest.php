<?php

namespace Tests\Feature\Booking;

use App\Domains\Booking\Application\Actions\GenerateNextSubscriptionDay;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Rules\UpcomingSubscriptionDays;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Tests\Feature\Booking\Concerns\BuildsSubscriptions;
use Tests\TestCase;

/**
 * Les journées d'un abonnement pas encore générées, pour le calendrier de sa fiche
 * (2026-12-17) : elles doivent être exactement celles que la génération créera.
 */
class UpcomingSubscriptionDaysTest extends TestCase
{
    use BuildsSubscriptions, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Lundi 21/12/2026, 6 journées, lun-mar-jeu-ven, tel que `CreateBooking` le pose. */
    private function parent(array $overrides = []): Booking
    {
        return $this->makeParent(array_merge([
            'pickup_date' => '2026-12-21',
            'days' => 6,
            'remaining_days' => 6,
            'circulation_days' => [1, 2, 4, 5],
            'next_recurring_date' => '2026-12-21 01:00:00',
            'subscription_end_date' => '2026-12-29',
        ], $overrides));
    }

    public function test_les_journees_a_venir_sont_celles_que_la_generation_cree(): void
    {
        $parent = $this->parent();

        $upcoming = UpcomingSubscriptionDays::for($parent);

        $generate = app(GenerateNextSubscriptionDay::class);
        for ($day = Carbon::parse('2026-12-22 01:00'); $day->lte('2027-01-05 01:00'); $day->addDay()) {
            Carbon::setTestNow($day);
            $generate($parent->id);
        }

        $created = Booking::where('parent_booking_id', $parent->id)->where('trip_type', 'go')
            ->orderBy('pickup_date')->pluck('pickup_date')->map(fn ($d) => Carbon::parse($d)->toDateString())->all();

        $this->assertSame($created, array_column($upcoming, 'date'));
        $this->assertSame([2, 3, 4, 5, 6], array_column($upcoming, 'number'));
        $this->assertSame([false, false, false, false, false], array_column($upcoming, 'is_makeup'));
    }

    public function test_au_milieu_de_l_abonnement_on_part_de_la_prochaine_journee(): void
    {
        // J1 à J3 faites (21, 22, 24) ; la génération du 25 tournera la nuit du 25.
        $upcoming = UpcomingSubscriptionDays::for($this->parent([
            'remaining_days' => 4,
            'next_recurring_date' => '2026-12-24 01:00:00',
        ]));

        $this->assertSame(['2026-12-25', '2026-12-28', '2026-12-29'], array_column($upcoming, 'date'));
        $this->assertSame([4, 5, 6], array_column($upcoming, 'number'));
    }

    public function test_les_rattrapages_viennent_apres_les_journees_normales(): void
    {
        $upcoming = UpcomingSubscriptionDays::for($this->parent([
            'remaining_days' => 2,
            'makeup_go_count' => 1,
            'next_recurring_date' => '2026-12-28 01:00:00',
        ]));

        $this->assertSame(['2026-12-29', '2026-12-31'], array_column($upcoming, 'date'));
        $this->assertSame([6, 7], array_column($upcoming, 'number'));
        $this->assertSame([false, true], array_column($upcoming, 'is_makeup'));
    }

    public function test_un_rattrapage_deja_genere_compte_dans_la_numerotation(): void
    {
        // 3 journées : J1 le 21, J2 le 22, J3 le 24, puis un premier rattrapage le 25 (J4).
        // Un second trajet reste dû : il sera J5, jamais un second J4.
        $parent = $this->parent([
            'days' => 3,
            'remaining_days' => 1,
            'makeup_go_count' => 1,
            'next_recurring_date' => '2026-12-27 01:00:00',
        ]);
        foreach (['2026-12-22', '2026-12-24', '2026-12-25'] as $date) {
            $this->makeChild($parent, ['pickup_date' => $date, 'status' => 'completed']);
        }

        $upcoming = UpcomingSubscriptionDays::for($parent->fresh());

        $this->assertSame([['date' => '2026-12-28', 'number' => 5, 'is_makeup' => true]], $upcoming);
    }

    public function test_un_aller_retour_sans_heure_de_retour_n_annonce_pas_de_rattrapage_de_retour(): void
    {
        // La génération ignore les retours dus sans heure de retour : la fiche aussi.
        $upcoming = UpcomingSubscriptionDays::for($this->parent([
            'round_trip' => true,
            'return_time' => null,
            'remaining_days' => 1,
            'makeup_return_count' => 2,
            'next_recurring_date' => '2026-12-28 01:00:00',
        ]));

        $this->assertSame([], $upcoming);
    }

    public function test_un_abonnement_resilie_ou_annule_n_a_rien_a_venir(): void
    {
        $this->assertSame([], UpcomingSubscriptionDays::for($this->parent(['subscription_terminated_at' => '2026-12-22 10:00:00'])));
        $this->assertSame([], UpcomingSubscriptionDays::for($this->parent(['status' => 'cancelled'])));
        $this->assertSame([], UpcomingSubscriptionDays::for($this->parent(['next_recurring_date' => null, 'remaining_days' => 1])));
    }

    public function test_une_course_fille_n_a_rien_a_venir(): void
    {
        $child = $this->makeChild($this->parent());

        $this->assertSame([], UpcomingSubscriptionDays::for($child));
    }

    public function test_la_fiche_rend_les_jours_et_leur_libelle(): void
    {
        $parent = $this->parent();
        $user = User::factory()->profil(Profil::Admin)->create(['password' => Hash::make('bon-mot-de-passe')]);
        $user->givePermissionTo(Permission::firstOrCreate(['name' => 'view-bookings', 'guard_name' => 'web']));
        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'bon-mot-de-passe'])->json('token');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson("/api/v1/admin/bookings/{$parent->id}")
            ->assertOk()
            ->assertJsonPath('circulation_days', [1, 2, 4, 5])
            ->assertJsonPath('circulation_days_label', 'Lun, Mar, Jeu, Ven (4j/7)')
            ->assertJsonPath('week_days', null)
            ->assertJsonPath('upcoming_days.0', ['date' => '2026-12-22', 'number' => 2, 'is_makeup' => false])
            ->assertJsonCount(5, 'upcoming_days');
    }
}
