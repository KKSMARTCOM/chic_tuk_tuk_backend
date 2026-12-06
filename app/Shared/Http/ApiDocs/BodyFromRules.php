<?php

namespace App\Shared\Http\ApiDocs;

use Attribute;

/**
 * Marque une méthode de contrôleur qui valide à la main, par les règles d'une méthode statique
 * de sa classe : la doc construit son corps JSON depuis ces règles (`DocumentBodyFromRules`).
 * Scramble ne suit pas un `Validator::make()` rangé dans une méthode privée.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class BodyFromRules
{
    public function __construct(public string $rulesMethod = 'rules') {}
}
