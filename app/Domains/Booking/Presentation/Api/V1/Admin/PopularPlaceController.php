<?php

namespace App\Domains\Booking\Presentation\Api\V1\Admin;

use App\Domains\Booking\Application\Journal\BookingJournal;
use App\Domains\Booking\Application\Data\AdminPopularPlacesData;
use App\Domains\Booking\Application\PopularPlacesCache;
use App\Shared\Http\ApiDocs\BodyFromRules;
use App\Domains\Booking\Domain\Rules\OsmPlaceFilter;
use App\Domains\Booking\Domain\Rules\PlaceText;
use App\Domains\Booking\Domain\Models\PopularPlace;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Les lieux populaires de la recherche de lieux, tenus par l'administrateur seul (spec
 * 2026-10-27-recherche-de-lieux, §5.1). Chaque route rend la liste entière ; chaque
 * écriture vide le cache de la recherche et trace au journal.
 */
#[Group('Booking — Admin')]
final class PopularPlaceController
{
    use GuardsInternalFailures;

    /** Les champs comparés pour le journal d'une modification. */
    private const TRACKED = ['name', 'landmark', 'aliases', 'lat', 'lng', 'is_active'];

    public function __construct(private readonly BookingJournal $journal) {}

    /**
     * Les lieux populaires de la recherche de lieux.
     *
     * Chaque route rend la liste entière.
     */
    public function index(Request $request): AdminPopularPlacesData
    {
        return $this->respond($request, 'la lecture des lieux populaires', fn () => null);
    }

    /**
     * Ajouter un lieu populaire.
     *
     * Nom unique sans casse ni accents (422 « Ce lieu existe déjà »), 10 autres noms au plus,
     * coordonnées dans la zone desservie. Rend la liste entière, en 200.
     */
    #[BodyFromRules]
    public function store(Request $request): AdminPopularPlacesData
    {
        return $this->respond($request, 'l\'ajout d\'un lieu populaire', function () use ($request) {
            $place = PopularPlace::create([
                ...$this->validated($request),
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
            $this->journal->popularPlaceAdded($place);
        });
    }

    /**
     * Modifier un lieu populaire.
     *
     * Rend la liste entière.
     */
    #[BodyFromRules]
    public function update(Request $request, string $place): AdminPopularPlacesData
    {
        return $this->respond($request, 'la modification d\'un lieu populaire', function () use ($request, $place) {
            $model = PopularPlace::findOrFail($place);
            $before = $model->only(self::TRACKED);
            $model->fill($this->validated($request, $model));

            $changes = [];
            foreach (self::TRACKED as $field) {
                if ($before[$field] !== $model->{$field}) {
                    $changes[$field] = ['from' => $before[$field], 'to' => $model->{$field}];
                }
            }
            if (! $changes) {
                return;
            }

            $model->updated_by = $request->user()->id;
            $model->save();
            $this->journal->popularPlaceUpdated($model, $changes);
        });
    }

    /**
     * Supprimer un lieu populaire.
     *
     * Rend la liste entière, en 200.
     */
    public function destroy(Request $request, string $place): AdminPopularPlacesData
    {
        return $this->respond($request, 'la suppression d\'un lieu populaire', function () use ($place) {
            $model = PopularPlace::findOrFail($place);
            $model->delete();
            $this->journal->popularPlaceRemoved($model->name);
        });
    }

    /**
     * Les règles d'un lieu populaire, lues aussi par la doc (`#[BodyFromRules]`).
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'landmark' => ['nullable', 'string', 'max:120'],
            'aliases' => ['nullable', 'array', 'max:10'],
            'aliases.*' => ['required', 'string', 'max:120'],
            'lat' => ['required', 'numeric', 'between:'.OsmPlaceFilter::MIN_LAT.','.OsmPlaceFilter::MAX_LAT],
            'lng' => ['required', 'numeric', 'between:'.OsmPlaceFilter::MIN_LNG.','.OsmPlaceFilter::MAX_LNG],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?PopularPlace $place = null): array
    {
        $zone = 'Le lieu est en dehors de la zone desservie.';
        $data = Validator::make($request->all(), self::rules(), [
            'name.required' => 'Le nom du lieu est obligatoire.',
            'name.max' => 'Le nom ne dépasse pas 120 caractères.',
            'landmark.max' => 'Le repère ne dépasse pas 120 caractères.',
            'aliases.max' => 'Dix autres noms au plus.',
            'aliases.*.required' => 'Un autre nom ne peut pas être vide.',
            'aliases.*.max' => 'Un autre nom ne dépasse pas 120 caractères.',
            'lat.required' => 'Placez le lieu sur la carte.',
            'lng.required' => 'Placez le lieu sur la carte.',
            'lat.between' => $zone,
            'lng.between' => $zone,
        ])->after(function ($validator) use ($request, $place) {
            $name = PlaceText::normalize((string) $request->input('name'));
            // Unique sans casse ni accents : la liste est petite, elle se lit entière.
            $taken = PopularPlace::query()->when($place, fn ($q) => $q->whereKeyNot($place->id))->pluck('name')
                ->contains(fn (string $other) => PlaceText::normalize($other) === $name);
            if ($name !== '' && $taken) {
                $validator->errors()->add('name', 'Ce lieu existe déjà');
            }
            // Les autres noms, sans doublon — sans casse ni accents, comme le nom.
            $seen = [];
            foreach ((array) $request->input('aliases', []) as $i => $alias) {
                $key = is_string($alias) ? PlaceText::normalize($alias) : '';
                if ($key !== '' && in_array($key, $seen, true)) {
                    $validator->errors()->add("aliases.{$i}", 'Cet autre nom est répété.');
                }
                $seen[] = $key;
            }
        })->validate();

        return [
            'name' => trim($data['name']),
            'landmark' => isset($data['landmark']) && trim($data['landmark']) !== '' ? trim($data['landmark']) : null,
            'aliases' => array_values(array_map('trim', $data['aliases'] ?? [])),
            'lat' => (float) $data['lat'],
            'lng' => (float) $data['lng'],
            'is_active' => (bool) ($data['is_active'] ?? $place?->is_active ?? true),
        ];
    }

    /** Une écriture, puis le cache vidé et la liste à jour, derrière la garde partagée. */
    private function respond(Request $request, string $what, callable $run): AdminPopularPlacesData
    {
        return $this->guard($request, $what, 'Le lieu n\'a pas pu être enregistré. Réessayez.', 'ADMIN_POPULAR_PLACES_WRITE_FAILED', function () use ($run) {
            $run();
            PopularPlacesCache::forget();

            return AdminPopularPlacesData::current();
        });
    }
}
