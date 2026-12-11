<?php

namespace Tests\Feature\Content;

use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Content\Domain\Models\FaqEntry;
use App\Domains\Content\Domain\Models\FaqSection;
use App\Domains\Content\Domain\Models\GlossaryTerm;
use App\Domains\Content\Domain\Models\Testimonial;
use App\Domains\Content\Domain\Models\TouristCircuit;
use App\Domains\Identity\Domain\Models\User;
use Tests\TestCase;

/** Les modèles du contenu vivent dans leur domaine ; `app/Models` n'existe plus (2026-12). */
class ContentModelsPlacementTest extends TestCase
{
    public function test_les_modeles_du_contenu_vivent_dans_leur_domaine(): void
    {
        foreach ([GlossaryTerm::class, FaqSection::class, FaqEntry::class, Testimonial::class, TouristCircuit::class] as $class) {
            $this->assertTrue(class_exists($class), $class);
        }
        $this->assertFalse(is_dir(app_path('Models')));
    }

    public function test_les_alias_stockes_ne_changent_pas(): void
    {
        $this->assertSame('glossary_term', (new GlossaryTerm)->getMorphClass());
        $this->assertSame('faq_section', (new FaqSection)->getMorphClass());
        $this->assertSame('faq_entry', (new FaqEntry)->getMorphClass());
        $this->assertSame('testimonial', (new Testimonial)->getMorphClass());
        $this->assertSame('tourist_circuit', (new TouristCircuit)->getMorphClass());
    }

    public function test_les_relations_traversent_les_domaines(): void
    {
        $this->assertInstanceOf(Testimonial::class, (new Booking)->testimonial()->getRelated());
        $this->assertInstanceOf(TouristCircuit::class, (new Booking)->touristCircuit()->getRelated());
        $this->assertInstanceOf(Testimonial::class, (new User)->testimonials()->getRelated());
        $this->assertInstanceOf(FaqEntry::class, (new FaqSection)->entries()->getRelated());
    }
}
