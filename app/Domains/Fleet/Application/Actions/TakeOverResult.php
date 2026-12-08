<?php

namespace App\Domains\Fleet\Application\Actions;

use App\Domains\Fleet\Domain\Models\InternalAssignment;

final class TakeOverResult
{
    public function __construct(
        public readonly ?InternalAssignment $endedAssignment,
        public readonly bool $activated,
    ) {}
}
