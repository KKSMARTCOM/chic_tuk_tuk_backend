<?php

namespace Tests\Feature\Content;

use App\Domains\Content\Application\Actions\DeleteGlossaryTerm;
use App\Domains\Content\Application\Actions\UpdateGlossaryTerm;
use App\Domains\Content\Domain\Models\GlossaryTerm;
use App\Domains\Content\Presentation\Api\V1\Admin\GlossaryController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/** Les écritures du glossaire sorties du contrôleur, et ses règles lisibles par la doc (2026-12). */
class GlossaryTermActionsTest extends TestCase
{
    use RefreshDatabase;

    private GlossaryTerm $solde;

    private GlossaryTerm $autre;

    protected function setUp(): void
    {
        parent::setUp();
        GlossaryTerm::query()->delete();
        $this->solde = GlossaryTerm::create(['term' => 'Solde dû', 'definition' => 'D']);
        $this->autre = GlossaryTerm::create(['term' => 'Échéance', 'definition' => 'E']);
    }

    public function test_renommer_son_terme_en_changeant_la_casse_passe(): void
    {
        $this->assertTrue(Validator::make(['term' => 'Solde Du'], GlossaryController::updateRules($this->solde), GlossaryController::MESSAGES)->passes());

        $refused = Validator::make(['term' => 'Solde Du'], GlossaryController::updateRules($this->autre), GlossaryController::MESSAGES);
        $this->assertTrue($refused->fails());
        $this->assertSame(['Ce terme existe déjà.'], $refused->errors()->get('term'));
    }

    public function test_la_modification_n_exige_rien(): void
    {
        $this->assertTrue(Validator::make(['is_visible' => true], GlossaryController::updateRules($this->solde))->passes());

        $refused = Validator::make([], GlossaryController::storeRules(), GlossaryController::MESSAGES);
        $this->assertSame(['Le terme est obligatoire.'], $refused->errors()->get('term'));
        $this->assertSame(['La définition est obligatoire.'], $refused->errors()->get('definition'));
    }

    public function test_un_terme_entoure_d_espaces_est_unique_sans_eux(): void
    {
        $refused = Validator::make(['term' => '  solde DU ', 'definition' => 'D'], GlossaryController::storeRules(), GlossaryController::MESSAGES);

        $this->assertSame(['Ce terme existe déjà.'], $refused->errors()->get('term'));
    }

    public function test_la_modification_dit_ce_qui_a_change(): void
    {
        $update = app(UpdateGlossaryTerm::class);

        $this->assertSame(['content' => false, 'visibility' => true], $update($this->solde, ['is_visible' => true]));
        $this->assertSame(['content' => true, 'visibility' => false], $update($this->solde, ['definition' => 'Nouvelle']));
        $this->assertSame(['content' => true, 'visibility' => true], $update($this->solde, ['definition' => 'Autre', 'is_visible' => false]));
        $this->assertSame('Autre', $this->solde->fresh()->definition);
    }

    public function test_la_suppression_rend_le_texte_du_terme(): void
    {
        $this->assertSame('Solde dû', app(DeleteGlossaryTerm::class)($this->solde));
        $this->assertNull(GlossaryTerm::find($this->solde->id));
    }
}
