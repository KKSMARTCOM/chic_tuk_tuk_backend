<?php

namespace App\Domains\Booking\Application;

use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Rules\QuoteCalendar;
use App\Domains\Booking\Domain\Rules\QuoteLines;
use App\Shared\Pdf\BrandedPdf;
use Carbon\Carbon;

/**
 * Le PDF du devis d'une réservation (2026-12-28), avec l'en-tête et le pied de page de la fiche
 * de rémunération. `html()` existe pour les tests : on vérifie le contenu sans décoder un PDF.
 */
final class BookingQuotePdf
{
    public function __construct(private readonly BrandedPdf $branded) {}

    public function html(Booking $booking, Carbon $issuedAt): string
    {
        return view('pdf.booking-quote', [
            ...$this->branded->viewData(),
            'number' => $booking->booking_number,
            // « Client » est posé d'office quand l'admin ne saisit pas de nom : ne pas l'imprimer.
            'clientName' => in_array($name = $booking->client_name ?? $booking->user?->name, ['Client', ''], true) ? null : $name,
            'phone' => $booking->phone ?? $booking->user?->phone,
            'lines' => QuoteLines::for($booking),
            'calendar' => QuoteCalendar::for($booking),
            'issuedAt' => $issuedAt->copy()->timezone('Africa/Porto-Novo'),
        ])->render();
    }

    public function render(Booking $booking, Carbon $issuedAt): string
    {
        return $this->branded->render($this->html($booking, $issuedAt));
    }
}
