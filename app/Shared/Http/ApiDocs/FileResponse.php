<?php

namespace App\Shared\Http\ApiDocs;

use Attribute;

/**
 * Marque une méthode de contrôleur qui répond un FICHIER (PDF, preuve, pièce d'identité) :
 * la doc annonce un contenu binaire du type donné au lieu du JSON que Scramble déduit
 * (`DocumentFileResponse`).
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class FileResponse
{
    public function __construct(public string $mediaType = 'application/octet-stream') {}
}
