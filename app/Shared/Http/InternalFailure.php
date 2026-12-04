<?php

namespace App\Shared\Http;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;
use Throwable;

/**
 * Une panne technique déjà journalisée par `GuardsInternalFailures`, rendue en
 * `500 {message, code}` par `ApiExceptionRenderer`.
 *
 * Levée plutôt que rendue : une méthode de contrôleur typée `: PaymentDetailData` ne peut
 * pas renvoyer une réponse d'erreur. `ShouldntReport` : le gestionnaire de Laravel ne la
 * journalise pas une seconde fois.
 */
final class InternalFailure extends RuntimeException implements ShouldntReport
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
