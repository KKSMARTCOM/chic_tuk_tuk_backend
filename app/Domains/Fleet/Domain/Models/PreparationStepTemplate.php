<?php

namespace App\Domains\Fleet\Domain\Models;

use App\Shared\Domain\HasUuid;
use Database\Factories\PreparationStepTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Une étape de la liste par défaut, proposée à tout nouveau contrat en attente (2026-10-20). */
#[UseFactory(PreparationStepTemplateFactory::class)]
class PreparationStepTemplate extends Model
{
    use HasFactory, HasUuid;

    protected $fillable = ['label', 'position'];

    protected $casts = ['position' => 'integer'];
}
