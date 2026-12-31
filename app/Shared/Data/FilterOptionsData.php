<?php

namespace App\Shared\Data;

/** Les choix d'un menu, par nom. */
final class FilterOptionsData extends BaseData
{
    public function __construct(
        /** @var list<FilterOptionData> */
        public array $options,
    ) {}
}
