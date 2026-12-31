<?php

namespace App\Shared\Data;

/** Un choix du menu d'une liste. */
final class FilterOptionData extends BaseData
{
    public function __construct(
        public string $id,
        public string $label,
        /** De quoi reconnaître deux noms voisins : un véhicule, ou « Compte inactif ». */
        public ?string $hint = null,
    ) {}
}
