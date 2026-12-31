<?php

namespace App\Domains\Booking\Application\Actions;

use App\Domains\Booking\Application\Data\AdminTripsData;
use App\Domains\Booking\Application\Data\TripPlaceData;
use App\Domains\Booking\Application\Data\TripRouteData;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Rules\CompletionDate;
use App\Domains\Booking\Domain\Rules\Neighborhoods;
use App\Shared\Support\Period;

/**
 * Les courses terminées d'une période, rattachées à leurs quartiers de départ et d'arrivée.
 *
 * Une course n'est dessinée que si ses deux bouts sont dans un quartier de la liste ; les autres
 * se comptent à part, pour que l'écran dise combien il en manque.
 */
final class BuildTrips
{
    public function __invoke(Period $period): AdminTripsData
    {
        // Les abonnements et les lieux connus répètent les mêmes positions : une ligne par paire.
        $pairs = Booking::query()->where('status', 'completed')
            ->whereRaw(CompletionDate::sql().' between ? and ?', [$period->from, $period->to])
            ->groupBy('from_lat', 'from_lng', 'to_lat', 'to_lng')
            ->selectRaw('from_lat, from_lng, to_lat, to_lng, count(*) as rides')->toBase()->get();

        $offMap = 0;
        $routes = $departures = $arrivals = [];
        foreach ($pairs as $pair) {
            $from = $this->neighborhood($pair->from_lat, $pair->from_lng);
            $to = $this->neighborhood($pair->to_lat, $pair->to_lng);
            if ($from === null || $to === null) {
                $offMap += $pair->rides;

                continue;
            }
            $routes[$from][$to] = ($routes[$from][$to] ?? 0) + $pair->rides;
            $departures[$from] = ($departures[$from] ?? 0) + $pair->rides;
            $arrivals[$to] = ($arrivals[$to] ?? 0) + $pair->rides;
        }

        return new AdminTripsData($period->from, $period->to, (int) $pairs->sum('rides'), $offMap, $this->places($departures, $arrivals), $this->routes($routes));
    }

    private function neighborhood(?string $lat, ?string $lng): ?string
    {
        return $lat === null || $lng === null ? null : Neighborhoods::nearest((float) $lat, (float) $lng);
    }

    /**
     * @param  array<string, int>  $departures
     * @param  array<string, int>  $arrivals
     * @return list<TripPlaceData>
     */
    private function places(array $departures, array $arrivals): array
    {
        $places = array_map(function (string $name) use ($departures, $arrivals) {
            ['lat' => $lat, 'lng' => $lng] = Neighborhoods::position($name);

            return new TripPlaceData($name, $lat, $lng, $departures[$name] ?? 0, $arrivals[$name] ?? 0);
        }, array_keys($departures + $arrivals));
        usort($places, fn (TripPlaceData $a, TripPlaceData $b) => [$b->departures + $b->arrivals, $a->name] <=> [$a->departures + $a->arrivals, $b->name]);

        return $places;
    }

    /**
     * @param  array<string, array<string, int>>  $routes
     * @return list<TripRouteData>
     */
    private function routes(array $routes): array
    {
        $list = [];
        foreach ($routes as $from => $destinations) {
            foreach ($destinations as $to => $count) {
                $list[] = new TripRouteData($from, $to, $count);
            }
        }
        usort($list, fn (TripRouteData $a, TripRouteData $b) => [$b->count, $a->from, $a->to] <=> [$a->count, $b->from, $b->to]);

        return $list;
    }
}
