<?php

namespace App\Domains\Booking\Presentation\Api\V1\Admin;

use App\Domains\Booking\Application\Actions\UpdatePricingSettings;
use App\Domains\Booking\Application\Data\PricingSettingsData;
use App\Domains\Booking\Application\Journal\BookingJournal;
use App\Domains\Booking\Domain\Models\PricingSettings;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;

/**
 * Le prix des courses, réglé par l'administration. Les pannes imprévues passent par la
 * garde partagée (`GuardsInternalFailures`).
 */
#[Group('Booking — Admin')]
final class PricingSettingsController
{
    use GuardsInternalFailures;

    /**
     * Les tarifs des courses.
     */
    public function show(Request $request): PricingSettingsData
    {
        return $this->guard($request, 'la lecture des tarifs', 'Les tarifs n\'ont pas pu être chargés. Réessayez.', 'PRICING_SETTINGS_READ_FAILED',
            fn () => PricingSettingsData::fromModel(PricingSettings::current()));
    }

    /**
     * Enregistrer les tarifs des courses.
     *
     * Le prix de base est aussi le minimum d'une course. Une réservation existante garde son
     * prix.
     */
    public function update(Request $request, PricingSettingsData $data, UpdatePricingSettings $update, BookingJournal $journal): PricingSettingsData
    {
        return $this->guard($request, 'l\'enregistrement des tarifs', 'Les tarifs n\'ont pas pu être enregistrés. Réessayez.', 'PRICING_SETTINGS_UPDATE_FAILED', function () use ($data, $update, $journal) {
            $before = PricingSettingsData::fromModel(PricingSettings::current())->toArray();
            $after = $update($data);
            $journal->pricingUpdated($before, $after->toArray());

            return $after;
        });
    }
}
