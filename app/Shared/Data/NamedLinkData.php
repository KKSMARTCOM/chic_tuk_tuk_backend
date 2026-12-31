<?php

namespace App\Shared\Data;

/**
 * Une personne nommée sur un écran, avec de quoi ouvrir sa fiche si l'appelant en a le droit.
 */
final class NamedLinkData extends BaseData
{
    public function __construct(
        /** `null` quand l'appelant n'a pas la permission d'ouvrir la fiche : le nom reste lisible. */
        public ?string $id,
        public string $name,
    ) {}
}
