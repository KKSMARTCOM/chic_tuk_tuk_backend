<?php

namespace App\Shared\Http\ApiDocs;

use Attribute;

/**
 * Marque une méthode de contrôleur qui répond 201 (elle renvoie `…->created()`) : la doc
 * documente sa réponse en 201 au lieu du 200 que Scramble déduit (`DocumentStatus`).
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class Created {}
