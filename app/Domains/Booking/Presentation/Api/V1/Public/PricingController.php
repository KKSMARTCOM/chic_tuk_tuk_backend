<?php

namespace App\Domains\Booking\Presentation\Api\V1\Public;

use App\Domains\Booking\Application\Actions\QuotePrice;
use App\Domains\Booking\Application\Data\CalculatePriceData;
use App\Domains\Booking\Application\Data\PriceQuoteData;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

#[Group('Booking — Public')]
final class PricingController
{
    /**
     * Le devis d'un trajet.
     *
     * Endpoint public : la validation est déclenchée par l'injection de
     * CalculatePriceData, le throttling est posé sur la route.
     *
     * Paramètres dans la query. Limitée à 60 par minute. `503` si l'itinéraire ne peut pas
     * être calculé.
     */
    public function quote(CalculatePriceData $data, QuotePrice $action): PriceQuoteData
    {
        try {
            return $action->execute($data);
        } catch (\Throwable $e) {
            // OpenRouteService injoignable, en quota ou itinéraire introuvable : ne pas
            // exposer le détail au public, mais le tracer pour le diagnostic.
            Log::error('Devis indisponible : ' . $e->getMessage(), ['exception' => $e]);

            throw new ServiceUnavailableHttpException(
                null,
                'Le calcul de l\'itinéraire est momentanément indisponible. Veuillez réessayer.',
            );
        }
    }
}
