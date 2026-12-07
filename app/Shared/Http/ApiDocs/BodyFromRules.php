<?php

namespace App\Shared\Http\ApiDocs;

use Attribute;

/**
 * Marque une méthode de contrôleur qui valide à la main, par les règles d'une méthode statique
 * de sa classe : la doc construit son corps JSON depuis ces règles (`DocumentBodyFromRules`).
 * Scramble ne suit pas un `Validator::make()` rangé dans une méthode privée.
 *
 * Avec `data`, les règles sont celles de cette classe `Data` : pour un DELETE, que Scramble
 * documente en paramètres de query alors que le corps porte les champs (2026-12-07, jeton
 * d'un appareil, qui ne doit jamais passer dans l'URL).
 *
 * `mediaType` : `multipart/form-data` pour un corps qui porte un fichier (la preuve d'un
 * versement) ; JSON par défaut.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class BodyFromRules
{
    /** @param  class-string|null  $data */
    public function __construct(
        public string $rulesMethod = 'rules',
        public ?string $data = null,
        public string $mediaType = 'application/json',
    ) {}
}
