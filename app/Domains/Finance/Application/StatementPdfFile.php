<?php

namespace App\Domains\Finance\Application;

/** Le PDF d'une fiche, prêt à servir : ses octets et son numéro (null pour un brouillon). */
final readonly class StatementPdfFile
{
    public function __construct(
        public string $bytes,
        public ?string $number,
    ) {}
}
