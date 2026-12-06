<?php

namespace Tests\Feature\Booking;

use App\Domains\Booking\Application\PopularPlacesCache;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Models\PopularPlace;
use App\Domains\Booking\Domain\Models\SubscriptionEnrollment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Les sept modèles de Booking vivent dans leur domaine (2026-12, spec §5), sans que rien
 * de ce que la base stocke ne change : les alias de la morph map restent les mêmes.
 */
class BookingModelsPlacementTest extends TestCase
{
    use RefreshDatabase;

    /** Les alias stockés en base AVANT le déménagement (`AppServiceProvider::MORPH_MAP`). */
    private const ALIASES = [
        'Booking' => 'booking',
        'SubscriptionEnrollment' => 'subscription_enrollment',
        'PopularPlace' => 'popular_place',
        'PromoCode' => 'promo_code',
        'Zone' => 'zone',
    ];

    private const MODELS = ['Booking', 'SubscriptionEnrollment', 'SubscriptionEnrollmentPerson', 'PricingSettings', 'PopularPlace', 'Zone', 'PromoCode'];

    public function test_les_modeles_de_booking_vivent_dans_leur_domaine(): void
    {
        foreach (self::MODELS as $name) {
            $this->assertTrue(class_exists("App\\Domains\\Booking\\Domain\\Models\\{$name}"), "{$name} dans le domaine");
            $this->assertFileDoesNotExist(app_path("Models/{$name}.php"));
        }
    }

    public function test_les_alias_stockes_ne_changent_pas(): void
    {
        foreach (self::ALIASES as $name => $alias) {
            $class = "App\\Domains\\Booking\\Domain\\Models\\{$name}";
            $this->assertSame($alias, (new $class)->getMorphClass(), $name);
        }
    }

    public function test_les_fabriques_suivent(): void
    {
        $this->assertInstanceOf(Booking::class, Booking::factory()->create());
        $this->assertInstanceOf(SubscriptionEnrollment::class, SubscriptionEnrollment::factory()->create());
    }

    public function test_le_cache_des_lieux_populaires_ne_garde_aucun_nom_de_classe(): void
    {
        PopularPlace::create(['name' => 'Dantokpa', 'lat' => 6.37, 'lng' => 2.43, 'is_active' => true]);

        $this->assertCount(1, PopularPlacesCache::active());
        $this->assertStringNotContainsString('App\\', serialize(Cache::get('popular-places.active')));
    }
}
