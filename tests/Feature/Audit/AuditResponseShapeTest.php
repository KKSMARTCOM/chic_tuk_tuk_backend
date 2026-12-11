<?php

namespace Tests\Feature\Audit;

use App\Domains\Audit\Application\ActivityJournal;
use App\Domains\Audit\Domain\Enums\ActivityEvent;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Content\Domain\Models\GlossaryTerm;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use Database\Seeders\ReferenceRolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\AssertsResponseSnapshots;
use Tests\TestCase;

/**
 * Le JSON du journal d'activité ne bouge pas d'un octet pendant le rangement (2026-12).
 *
 * Instantanés pris sur le code d'AVANT le rangement : `tests/Fixtures/audit-responses`, statut
 * compris. Quatre lignes posées entre le 2026-12-10 et le 2026-12-11, une heure au moins d'écart
 * entre deux (aucun ex æquo), dont une au code disparu du catalogue ; requêtes le 2026-12-11 à 08:00.
 *
 * Régénérer (seulement pour un changement VOULU du JSON) : `UPDATE_SNAPSHOTS=1`.
 */
class AuditResponseShapeTest extends TestCase
{
    use AssertsResponseSnapshots;
    use RefreshDatabase;

    private const DIR = 'audit-responses';

    private string $adminToken;

    private string $ownerToken;

    private User $awa;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceRolesAndPermissionsSeeder::class);
        $this->awa = $this->account(Profil::Admin, 'Awa Admin', 'awa@chictuktuk.com', '+22990000001');
        $this->awa->givePermissionTo(Permission::findOrCreate('view-activity-log', 'web'));
        $this->account(Profil::Owner, 'Paul Proprio', 'paul@chictuktuk.com', '+22990000002');
        $this->adminToken = $this->login('awa@chictuktuk.com');
        $this->ownerToken = $this->login('paul@chictuktuk.com');
        $this->booking = Booking::factory()->create(['booking_number' => 'CTT-AUDIT01']);
        $term = GlossaryTerm::create(['term' => 'Terme d\'essai du journal', 'definition' => 'D']);
        // Les connexions et les créations ont écrit leurs lignes : le jeu ne dépend que de la suite.
        Activity::query()->delete();

        $journal = app(ActivityJournal::class);
        $this->travelTo('2026-12-10 09:00:00');
        $journal->record(ActivityEvent::BookingCreated, $this->booking, 'a créé la course CTT-AUDIT01', causer: $this->awa);
        $this->travelTo('2026-12-10 10:00:00');
        $journal->record(ActivityEvent::PricingUpdated, null, 'a modifié les tarifs des courses',
            $journal->changes(['base_price' => 500], ['base_price' => 600]), causer: $this->awa);
        $this->travelTo('2026-12-11 07:00:00');
        $journal->record(ActivityEvent::GlossaryTermCreated, $term, 'a ajouté le terme « Terme d\'essai du journal » au glossaire', causer: $this->awa);
        $this->travelTo('2026-12-11 07:30:00');
        activity('activity')->event('booking.ancien_code')->withProperties(['actor' => 'Système'])->log('a fait un geste disparu');
        $this->travelTo('2026-12-11 08:00:00');
    }

    public function test_lectures(): void
    {
        $get = fn (string $query = '') => $this->as($this->adminToken)->getJson('/api/v1/admin/activity-log'.$query);

        $this->snapshot(self::DIR, 'index', $get());
        $this->snapshot(self::DIR, 'event-groupe', $get('?filter[event]=booking.'));
        $this->snapshot(self::DIR, 'event-code', $get('?filter[event]=settings.pricing_updated'));
        $this->snapshot(self::DIR, 'objet', $get("?filter[subject_id]={$this->booking->id}"));
        $this->snapshot(self::DIR, 'auteur', $get("?filter[causer_id]={$this->awa->id}"));
        $this->snapshot(self::DIR, 'dates', $get('?filter[from]=2026-12-11&filter[to]=2026-12-11'));
        $this->snapshot(self::DIR, 'date-mal-saisie', $get('?filter[from]=10/12/2026'));
        $this->snapshot(self::DIR, 'recherche', $get('?filter[search]=glossaire'));
        $this->snapshot(self::DIR, 'tri-page', $get('?sort=created_at&per_page=2&page=2'));
    }

    public function test_refus(): void
    {
        $this->snapshot(self::DIR, 'tri-hors-liste', $this->as($this->adminToken)->getJson('/api/v1/admin/activity-log?sort=inconnu'));
        $this->snapshot(self::DIR, 'proprietaire', $this->as($this->ownerToken)->getJson('/api/v1/admin/activity-log'));
        Auth::forgetGuards();
        $this->snapshot(self::DIR, 'sans-jeton', $this->withHeaders(['Authorization' => ''])->getJson('/api/v1/admin/activity-log'));
    }

    public function test_panne(): void
    {
        Log::spy();
        Schema::drop('activity_log');

        $this->as($this->adminToken)->getJson('/api/v1/admin/activity-log')
            ->assertStatus(500)
            ->assertJsonPath('code', 'ACTIVITY_LOG_READ_FAILED')
            ->assertJsonPath('message', 'Le journal d\'activité n\'a pas pu être chargé. Réessayez.');
        Log::shouldHaveReceived('error')
            ->withArgs(fn (string $message) => str_starts_with($message, 'Erreur lors de la lecture du journal d\'activité : '))
            ->once();
    }

    private function account(Profil $profil, string $name, string $email, string $phone): User
    {
        return User::factory()->profil($profil)->create([
            'name' => $name, 'email' => $email, 'phone' => $phone, 'adresse' => 'Cotonou',
            'password' => Hash::make('Bon-mot-de-passe1!'), 'is_active' => true,
        ]);
    }

    private function login(string $email): string
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'Bon-mot-de-passe1!'])->json('token');
    }

    private function as(string $token): static
    {
        Auth::forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token);
    }
}
