<?php

namespace App\Shared\Http\ApiDocs;

use Attribute;

/**
 * Marque une méthode de contrôleur qui répond 204 sans corps (`response()->noContent()`
 * derrière la garde, que Scramble ne voit pas) : la doc la documente en 204
 * (`DocumentStatus`).
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class NoContent {}
