<?php

namespace App\Domains\Content\Domain\Models;

use App\Shared\Domain\HasUuid;
use Illuminate\Database\Eloquent\Model;

/** Une rubrique de la FAQ des propriétaires (2026-10-22). */
class FaqSection extends Model
{
    use HasUuid;

    protected $fillable = ['title', 'position'];

    protected $casts = ['position' => 'integer'];

    public function entries()
    {
        return $this->hasMany(FaqEntry::class)->orderBy('position');
    }
}
