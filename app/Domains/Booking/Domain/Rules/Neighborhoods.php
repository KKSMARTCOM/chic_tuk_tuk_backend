<?php

namespace App\Domains\Booking\Domain\Rules;

/**
 * Les quartiers de Cotonou, d'Abomey-Calavi et des environs, et celui dont une position est la
 * plus proche. Une course n'enregistre pas son quartier : on le déduit de ses deux positions.
 *
 * Positions relevées dans OpenStreetMap le 31/12/2026.
 */
final class Neighborhoods
{
    private const RADIUS_METERS = 2000;

    /** Un peu plus que le rayon, en degrés : écarte sans calcul les quartiers éloignés. */
    private const NEARBY_DEGREES = 0.019;

    /** Nom → latitude, longitude. */
    private const POSITIONS = [
        // Cotonou
        'Abokicodji' => [6.36828, 2.44112],
        'Agla' => [6.37547, 2.36923],
        'Ahouansori' => [6.38837, 2.42121],
        'Aïbatin' => [6.36222, 2.38013],
        'Aïdjèdo' => [6.37962, 2.42177],
        'Akpakpa' => [6.35886, 2.45563],
        'Avotrou' => [6.37893, 2.47204],
        'Cadjèhoun' => [6.36144, 2.39940],
        'Dantokpa' => [6.37553, 2.43140],
        'Djidjè' => [6.38304, 2.43142],
        'Donaten' => [6.36378, 2.46517],
        'Fidjrossè' => [6.35250, 2.36755],
        'Fifadji' => [6.39286, 2.40067],
        'Finagnon' => [6.36381, 2.47677],
        'Fiyégnon' => [6.35444, 2.37184],
        'Ganhi' => [6.35476, 2.43810],
        'Gbégamey' => [6.36406, 2.41305],
        'Gbèdégbé' => [6.36603, 2.38050],
        'Gbèdjromèdé' => [6.38088, 2.42045],
        'Gbéto' => [6.34633, 2.40680],
        'Haie Vive' => [6.35522, 2.39761],
        'Hindé' => [6.37909, 2.43348],
        'Houéyiho' => [6.37241, 2.39395],
        'Kindonou' => [6.39148, 2.36290],
        'Kouhounou' => [6.38801, 2.38004],
        'Kowégbo' => [6.38654, 2.47130],
        'Kpassiguèkon' => [6.39172, 2.43378],
        'Ladji' => [6.39075, 2.43061],
        'Mèdédjro' => [6.38630, 2.41259],
        'Menontin' => [6.38800, 2.37356],
        'Minontchou' => [6.39082, 2.45289],
        'Missèbo' => [6.36546, 2.43530],
        'Placodji' => [6.35239, 2.43303],
        'Sainte-Rita' => [6.37921, 2.41321],
        'Suru-Léré' => [6.37674, 2.46695],
        'Tokplégbé' => [6.36584, 2.49053],
        'Vossa' => [6.38877, 2.41610],
        'Xwlacodji' => [6.35318, 2.43856],
        'Yénawa' => [6.39047, 2.46138],
        'Zogbo' => [6.39252, 2.39429],
        'Zongo' => [6.35689, 2.42734],
        // Abomey-Calavi et environs
        'Abomey-Calavi' => [6.44387, 2.35274],
        'Agori' => [6.44828, 2.34785],
        'Akassato' => [6.50737, 2.36564],
        'Atrokpocodji' => [6.39155, 2.32355],
        'Cococodji' => [6.38748, 2.27206],
        'Cocotomey' => [6.39178, 2.30125],
        'Dèkoungbé' => [6.37535, 2.32782],
        'Godomey' => [6.38544, 2.34324],
        'Hêvié' => [6.41386, 2.25711],
        'Maria-Gléta' => [6.42195, 2.30426],
        'Ouèdo' => [6.45244, 2.26709],
        'Séminaire' => [6.44308, 2.33361],
        'Tankpè' => [6.42507, 2.31931],
        'Togba' => [6.46514, 2.30486],
        'Togbin' => [6.37324, 2.30891],
        'Togoudo' => [6.40714, 2.33452],
        'Tokan' => [6.45309, 2.31634],
        'Womey' => [6.40608, 2.30469],
        'Zoca' => [6.46394, 2.35055],
        'Zogbadjè' => [6.42363, 2.33479],
        'Zopah' => [6.50116, 2.35403],
        'Ekpè' => [6.38773, 2.54200],
        'Sèmè-Kpodji' => [6.38147, 2.60446],
    ];

    /** Le quartier le plus proche, `null` à plus de 2 km de tous. */
    public static function nearest(float $lat, float $lng): ?string
    {
        $nearest = null;
        $shortest = self::RADIUS_METERS;
        foreach (self::POSITIONS as $name => [$placeLat, $placeLng]) {
            if (abs($placeLat - $lat) > self::NEARBY_DEGREES || abs($placeLng - $lng) > self::NEARBY_DEGREES) {
                continue;
            }
            $distance = PlaceText::distanceMeters($lat, $lng, $placeLat, $placeLng);
            if ($distance <= $shortest) {
                [$nearest, $shortest] = [$name, $distance];
            }
        }

        return $nearest;
    }

    /** @return array{lat: float, lng: float}|null */
    public static function position(string $name): ?array
    {
        $position = self::POSITIONS[$name] ?? null;

        return $position ? ['lat' => $position[0], 'lng' => $position[1]] : null;
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_keys(self::POSITIONS);
    }
}
