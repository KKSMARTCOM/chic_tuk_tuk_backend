<?php

namespace Tests\Feature\Booking;

use App\Domains\Booking\Application\BookingQuotePdf;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Rules\QuoteCalendar;
use App\Domains\Workforce\Domain\Models\Driver;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ce que porte le devis d'une réservation, et ce qu'il ne dit jamais au client. */
class BookingQuotePdfTest extends TestCase
{
    use RefreshDatabase;

    private function html(array $attributes = []): string
    {
        $booking = Booking::factory()->create($attributes + [
            'client_name' => 'Awa Dossou', 'phone' => '+22997000000', 'from_location' => 'Agla', 'to_location' => 'Fidjrossè',
            'pickup_date' => '2027-01-04', 'pickup_time' => '07:00', 'base_price' => 1500, 'total_price' => 1500, 'distance' => 12,
        ]);

        return app(BookingQuotePdf::class)->html($booking, Carbon::parse('2026-12-28 09:42:00', 'UTC'));
    }

    private function subscription(array $attributes = []): array
    {
        return $attributes + [
            'is_recurring' => true, 'days' => 20, 'remaining_days' => 20, 'circulation_days' => [1, 2, 4, 5],
            'subscription_end_date' => '2027-02-05', 'round_trip' => true, 'return_time' => '17:00', 'total_price' => 60_000,
        ];
    }

    /** Les lignes « libellé → valeur » du tableau. */
    private function lines(string $html): array
    {
        preg_match_all('#<td class="label">(.*?)</td>\s*<td>(.*?)</td>#s', $html, $rows);

        return array_combine($rows[1], array_map('trim', $rows[2]));
    }

    public function test_a_subscription_quote(): void
    {
        $this->assertSame([
            'Type de réservation' => 'Abonnement, aller-retour',
            'Départ' => 'Agla',
            'Arrivée' => 'Fidjrossè',
            'Période' => 'du 04/01/2027 au 05/02/2027',
            'Nombre de jours' => '20',
            'Jours de circulation' => 'Lun, Mar, Jeu, Ven',
            'Heure de départ' => '07:00',
            'Heure de retour' => '17:00',
            'Prix du trajet aller' => '1 500 F CFA',
            'Prix du trajet retour' => '1 500 F CFA',
            'Prix par jour' => '3 000 F CFA',
            'PRIX TOTAL' => '60 000 F CFA',
        ], $this->lines($this->html($this->subscription())));
    }

    public function test_a_single_ride_has_no_subscription_line(): void
    {
        $this->assertSame([
            'Type de réservation' => 'Course simple',
            'Départ' => 'Agla',
            'Arrivée' => 'Fidjrossè',
            'Date' => '04/01/2027',
            'Heure de départ' => '07:00',
            'PRIX TOTAL' => '1 500 F CFA',
            'Instructions' => 'Sonner deux fois',
        ], $this->lines($this->html(['special_requests' => 'Sonner deux fois'])));
    }

    public function test_different_surcharges_add_up(): void
    {
        $lines = $this->lines($this->html($this->subscription(['days' => 5, 'base_price' => 1500, 'total_price' => 20_000])));

        $this->assertSame('1 500 F CFA', $lines['Prix du trajet aller']);
        $this->assertSame('2 500 F CFA', $lines['Prix du trajet retour']);
        $this->assertSame('4 000 F CFA', $lines['Prix par jour']);
        $this->assertSame('20 000 F CFA', $lines['PRIX TOTAL']);
    }

    public function test_the_header_the_date_and_the_footer(): void
    {
        $html = $this->html();

        foreach (['DEVIS RÉSERVATION CHIC TUK TUK', 'CTT-', 'Awa Dossou', '+22997000000', 'KOKA MOBILITY SARL', 'Fait à Cotonou, le 28/12/2026 à 10:42'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('Projet :', $html);
        $this->assertStringNotContainsString('Objet :', $html);
    }

    /** « Client » est le nom posé d'office quand l'admin n'en saisit pas. */
    public function test_the_default_client_name_is_not_printed(): void
    {
        $this->assertStringNotContainsString('<b>Client', $this->html(['client_name' => 'Client']));
    }

    public function test_nothing_internal_is_printed(): void
    {
        $driver = Driver::factory()->create();
        $driver->user->update(['name' => 'Koffi Agent']);
        $html = preg_replace('#<style>.*?</style>|src="data:[^"]*"#s', '', $this->html(['driver_id' => $driver->id, 'status' => 'confirmed', 'commission' => 225, 'driver_earning' => 1275]));

        foreach (['km', 'Distance', 'ommission', 'Koffi', '225', '1 275'] as $text) {
            $this->assertStringNotContainsString($text, $html);
        }
    }

    public function test_text_is_escaped(): void
    {
        $this->assertStringContainsString('Marché &lt;Dantokpa&gt; &amp; fils', $this->html(['from_location' => 'Marché <Dantokpa> & fils']));
    }

    /** Un lien collé d'un bloc se coupe dans sa cellule, et les retours à la ligne restent. */
    public function test_long_links_and_line_breaks_stay_in_the_cell(): void
    {
        preg_match('#table\.a td \{([^}]*)\}#', $this->html(), $cell);

        $this->assertStringContainsString('overflow-wrap: break-word', $cell[1]);
        $this->assertStringContainsString('white-space: pre-line', $cell[1]);
    }

    public function test_it_renders_a_pdf(): void
    {
        $this->assertStringStartsWith('%PDF', app(BookingQuotePdf::class)->render(Booking::factory()->create(), now()));
    }

    /** Les journées du calendrier, « date => libellé ». */
    private function days(array $attributes = []): array
    {
        $booking = Booking::factory()->make($this->subscription($attributes) + ['pickup_date' => '2027-01-04', 'pickup_time' => '07:00']);
        $days = [];
        foreach (QuoteCalendar::for($booking)['months'] as $month) {
            foreach (array_merge(...$month['weeks']) as $cell) {
                if ($cell['label'] ?? null) {
                    $days[$cell['date']] = $cell['label'];
                }
            }
        }

        return $days;
    }

    public function test_the_calendar_lists_every_day_of_the_subscription(): void
    {
        $days = $this->days();

        $this->assertCount(20, $days);
        $this->assertSame('J1', $days['2027-01-04']);
        $this->assertSame('J2', $days['2027-01-05']);
        $this->assertArrayNotHasKey('2027-01-06', $days);
        $this->assertSame('J3', $days['2027-01-07']);
        $this->assertSame('2027-02-05', array_key_last($days));
        $this->assertSame('J20', $days['2027-02-05']);
    }

    /** La période imprimée en première page s'allonge avec les rattrapages : le calendrier la suit. */
    public function test_the_calendar_runs_to_the_recorded_end(): void
    {
        $days = $this->days(['subscription_end_date' => '2027-02-08']);

        $this->assertSame('J20', $days['2027-02-05']);
        $this->assertSame('Rattr.', $days['2027-02-08']);
    }

    public function test_months_start_on_monday_and_are_complete(): void
    {
        $month = QuoteCalendar::for(Booking::factory()->make($this->subscription() + ['pickup_date' => '2027-01-04']))['months'][0];

        $this->assertSame('Janvier 2027', $month['name']);
        $this->assertSame([null, null, null, null, 1, 2, 3], array_map(fn ($cell) => $cell['day'] ?? null, $month['weeks'][0]));
        $this->assertSame(31, count(array_filter(array_merge(...$month['weeks']))));
    }

    public function test_the_calendar_has_its_own_page(): void
    {
        $html = $this->html($this->subscription());

        $this->assertStringContainsString('CALENDRIER DE PASSAGE', $html);
        $this->assertStringContainsString('20 journées, du 04/01/2027 au 05/02/2027', $html);
        $this->assertStringContainsString('Janvier 2027', $html);
        $this->assertStringContainsString('Février 2027', $html);
        $this->assertSame(1, substr_count($html, 'class="calendar-page"'));
        // Six mois par page : un an tient sur deux.
        $this->assertSame(2, substr_count($this->html($this->subscription(['days' => 200, 'subscription_end_date' => '2027-12-17'])), 'class="calendar-page"'));
    }

    public function test_a_single_ride_has_no_calendar(): void
    {
        $this->assertStringNotContainsString('CALENDRIER', $this->html());
    }
}
