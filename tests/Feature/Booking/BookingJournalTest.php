<?php

namespace Tests\Feature\Booking;

use App\Domains\Audit\Domain\Enums\ActivityEvent;
use App\Domains\Booking\Application\Journal\BookingJournal;
use App\Domains\Booking\Domain\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Les traces de Booking, sorties de `ActivityJournal` mot pour mot (2026-12).
 */
class BookingJournalTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_journal_de_booking_ecrit_les_memes_phrases(): void
    {
        $booking = Booking::factory()->create();

        app(BookingJournal::class)->bookingStatusChanged($booking, 'pending', 'confirmed');
        app(BookingJournal::class)->popularPlaceRemoved('Étoile Rouge');

        $changed = Activity::where('event', ActivityEvent::BookingStatusChanged->value)->sole();
        $this->assertSame("a passé la course {$booking->booking_number} de « En attente » à « Confirmée »", $changed->description);
        $this->assertSame($booking->id, $changed->subject_id);

        $removed = Activity::where('event', ActivityEvent::PopularPlaceRemoved->value)->sole();
        $this->assertSame('a supprimé le lieu populaire « Étoile Rouge »', $removed->description);
    }

    public function test_une_tache_planifiee_signe_au_nom_du_systeme(): void
    {
        $booking = Booking::factory()->create();

        app(BookingJournal::class)->bookingExpired($booking);

        $this->assertSame('Système', Activity::where('event', ActivityEvent::BookingExpired->value)->sole()->properties['actor']);
    }
}
