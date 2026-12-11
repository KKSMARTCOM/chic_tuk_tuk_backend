<?php

namespace App\Domains\Content\Presentation\Api\V1\Admin;

use App\Domains\Content\Application\Actions\CreateGlossaryTerm;
use App\Domains\Content\Application\Actions\DeleteGlossaryTerm;
use App\Domains\Content\Application\Actions\ShowAdminGlossary;
use App\Domains\Content\Application\Actions\UpdateGlossaryTerm;
use App\Domains\Content\Application\Data\AdminGlossaryData;
use App\Domains\Content\Application\Journal\ContentJournal;
use App\Domains\Content\Domain\Models\GlossaryTerm;
use App\Shared\Http\ApiDocs\BodyFromRules;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Le glossaire des propriétaires, écrit par l'administrateur seul (2026-10-30). Chaque route rend
 * le glossaire entier ; le contrôleur trace.
 */
#[Group('Content — Admin')]
final class GlossaryController
{
    use GuardsInternalFailures;

    /** UN code pour les 4 routes, lecture comprise : le changer modifierait ce que l'API sert en cas de panne. */
    private const MESSAGE = 'Le glossaire n\'a pas pu être enregistré. Réessayez.';

    private const CODE = 'ADMIN_GLOSSARY_WRITE_FAILED';

    public const MESSAGES = [
        'term.required' => 'Le terme est obligatoire.',
        'term.max' => 'Le terme ne dépasse pas 255 caractères.',
        'definition.required' => 'La définition est obligatoire.',
    ];

    public function __construct(private readonly ContentJournal $journal) {}

    public function show(Request $request, ShowAdminGlossary $show): AdminGlossaryData
    {
        return $this->guard($request, 'la lecture du glossaire', self::MESSAGE, self::CODE, fn () => $show());
    }

    #[BodyFromRules(rulesMethod: 'storeRules')]
    public function store(Request $request, CreateGlossaryTerm $create, ShowAdminGlossary $show): AdminGlossaryData
    {
        return $this->guard($request, 'l\'ajout d\'un terme', self::MESSAGE, self::CODE, function () use ($request, $create, $show) {
            $term = $create($this->validated($request, self::storeRules()));
            $this->journal->glossaryTermCreated($term);

            return $show();
        });
    }

    #[BodyFromRules(rulesMethod: 'updateRules')]
    public function update(Request $request, string $id, UpdateGlossaryTerm $update, ShowAdminGlossary $show): AdminGlossaryData
    {
        return $this->guard($request, 'la modification d\'un terme', self::MESSAGE, self::CODE, function () use ($request, $id, $update, $show) {
            $term = GlossaryTerm::findOrFail($id);
            $changes = $update($term, $this->validated($request, self::updateRules($term)));
            if ($changes['content']) {
                $this->journal->glossaryTermUpdated($term);
            }
            if ($changes['visibility']) {
                $this->journal->glossaryTermVisibility($term);
            }

            return $show();
        });
    }

    public function destroy(Request $request, string $id, DeleteGlossaryTerm $delete, ShowAdminGlossary $show): AdminGlossaryData
    {
        return $this->guard($request, 'la suppression d\'un terme', self::MESSAGE, self::CODE, function () use ($id, $delete, $show) {
            $this->journal->glossaryTermDeleted($delete(GlossaryTerm::findOrFail($id)));

            return $show();
        });
    }

    /** @return array<string, mixed> */
    public static function storeRules(): array
    {
        return self::rules(['required'], null);
    }

    /**
     * Les seuls champs envoyés sont validés (« Tout montrer » n'envoie que `is_visible`).
     *
     * @return array<string, mixed>
     */
    public static function updateRules(?GlossaryTerm $current = null): array
    {
        return self::rules(['sometimes', 'required'], $current);
    }

    /**
     * @param  list<string>  $required
     * @return array<string, mixed>
     */
    private static function rules(array $required, ?GlossaryTerm $current): array
    {
        return [
            'term' => [...$required, 'string', 'max:255', function ($attribute, $value, $fail) use ($current) {
                if (is_string($value) && GlossaryTerm::where('term_key', GlossaryTerm::keyOf($value))->when($current, fn ($q) => $q->whereKeyNot($current->id))->exists()) {
                    $fail('Ce terme existe déjà.');
                }
            }],
            'definition' => [...$required, 'string', 'max:20000'],
            'is_visible' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed> les champs validés, le terme sans ses espaces autour
     */
    private function validated(Request $request, array $rules): array
    {
        $data = Validator::make($request->all(), $rules, self::MESSAGES)->validate();
        if (array_key_exists('term', $data)) {
            $data['term'] = trim($data['term']);
        }

        return $data;
    }
}
