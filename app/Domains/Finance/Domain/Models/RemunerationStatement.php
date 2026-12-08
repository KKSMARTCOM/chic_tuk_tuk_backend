<?php

namespace App\Domains\Finance\Domain\Models;

use App\Domains\Identity\Domain\Models\User;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Shared\Domain\HasUuid;
use Database\Factories\RemunerationStatementFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Une fiche de rémunération : un contrat véhicule, un mois (2026-09-30).
 *
 * ⚠️ Une fiche validée ne se modifie JAMAIS : elle s'annule, et un brouillon la remplace.
 */
#[UseFactory(RemunerationStatementFactory::class)]
class RemunerationStatement extends Model
{
    use HasFactory, HasUuid;

    protected $fillable = [
        'vehicle_contract_id', 'month', 'status', 'number',
        'deducted_internet', 'deducted_spotify', 'deducted_manager',
        'opening_internet', 'opening_spotify', 'opening_manager', 'note',
        'repair_opened', 'repair_deducted',
        'figures', 'balance_due', 'validated_by', 'validated_at', 'pdf_path', 'sent_at',
        'cancelled_by', 'cancelled_at', 'cancel_reason', 'replaces_id',
        'issued_on', 'delivery', 'pdf_generated_at', 'pdf_purged_at', 'owner_download_count',
    ];

    protected $casts = [
        'month' => 'date',
        'deducted_internet' => 'decimal:2',
        'deducted_spotify' => 'decimal:2',
        'deducted_manager' => 'decimal:2',
        'opening_internet' => 'decimal:2',
        'opening_spotify' => 'decimal:2',
        'opening_manager' => 'decimal:2',
        'repair_opened' => 'decimal:2',
        'repair_deducted' => 'decimal:2',
        'figures' => 'array',
        'balance_due' => 'decimal:2',
        'validated_at' => 'datetime',
        'sent_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'issued_on' => 'date',
        'pdf_generated_at' => 'datetime',
        'pdf_purged_at' => 'datetime',
        'owner_download_count' => 'integer',
    ];

    public function contract()
    {
        return $this->belongsTo(VehicleContract::class, 'vehicle_contract_id');
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function validator()
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function monthKey(): string
    {
        return $this->month->format('Y-m');
    }

    /**
     * Les fiches sont-elles ouvertes aux propriétaires ? (2026-10-02) Éteint, le
     * propriétaire n'en voit aucune et aucune ne lui part ; l'administration, elle, les
     * prépare et les valide sans envoi.
     */
    public static function visibleToOwners(): bool
    {
        return filter_var(config('remuneration.owner_visible'), FILTER_VALIDATE_BOOLEAN);
    }

    /** `expired` : effacé au bout d'un an ; `preparing` : la tâche en file ne l'a pas encore produit. */
    public function pdfState(): string
    {
        return match (true) {
            $this->pdf_purged_at !== null => 'expired',
            $this->pdf_path === null => 'preparing',
            default => 'ready',
        };
    }

    public function ownerDownloadsLeft(): int
    {
        return max(0, (int) config('remuneration.owner_download_limit') - (int) $this->owner_download_count);
    }
}
