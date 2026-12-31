<?php

namespace App\Domains\Booking\Application\Actions;

use App\Domains\Booking\Domain\Rules\Neighborhoods;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Le tracé d'un trajet entre deux quartiers, le long des rues, par OpenRouteService.
 *
 * Seules les positions de la liste fixe partent au service : ni client, ni adresse. Un tracé obtenu
 * est gardé pour de bon ; un échec ne l'est pas, et sera redemandé.
 */
final class FindTripPath
{
    /** L'écran trace une ligne droite en attendant : inutile de retenir la requête plus longtemps. */
    private const TIMEOUT_SECONDS = 8;

    /** Le mètre près suffit à l'œil et allège la réponse. */
    private const DECIMALS = 5;

    /** @return list<array{float, float}>|null latitude puis longitude de chaque point */
    public function __invoke(string $from, string $to): ?array
    {
        if ($from === $to) {
            return null;
        }

        $key = 'trip-path:'.md5($from.'|'.$to);
        $path = Cache::get($key) ?? $this->ask($from, $to);
        if ($path !== null) {
            Cache::forever($key, $path);
        }

        return $path;
    }

    /** @return list<array{float, float}>|null */
    private function ask(string $from, string $to): ?array
    {
        try {
            $response = Http::withHeaders(['Authorization' => config('services.openrouteservice.key')])
                ->timeout(self::TIMEOUT_SECONDS)
                ->post(MeasureRouteDistance::DIRECTIONS_URL.'/geojson', [
                    'coordinates' => [$this->point($from), $this->point($to)],
                    'radiuses' => [MeasureRouteDistance::SNAP_RADIUS_METERS, MeasureRouteDistance::SNAP_RADIUS_METERS],
                ]);
        } catch (ConnectionException $e) {
            Log::warning("[trajets] Tracé {$from} → {$to} sans réponse : {$e->getMessage()}");

            return null;
        }

        $points = $response->successful() ? $response->json('features.0.geometry.coordinates') : null;
        if (! is_array($points) || count($points) < 2) {
            Log::warning("[trajets] Tracé {$from} → {$to} refusé ({$response->status()})");

            return null;
        }

        return array_map(fn (array $point) => [round($point[1], self::DECIMALS), round($point[0], self::DECIMALS)], $points);
    }

    /** @return array{float, float} longitude d'abord, comme l'attend le service */
    private function point(string $name): array
    {
        ['lat' => $lat, 'lng' => $lng] = Neighborhoods::position($name);

        return [$lng, $lat];
    }
}
