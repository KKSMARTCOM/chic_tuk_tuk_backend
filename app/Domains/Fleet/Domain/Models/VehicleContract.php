<?php

namespace App\Domains\Fleet\Domain\Models;

use App\Domains\Finance\Domain\Models\OwnerDisbursement;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Domains\Workforce\Domain\Models\LeaveRequest;
use App\Shared\Domain\HasUuid;
use Carbon\Carbon;
use Database\Factories\VehicleContractFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[UseFactory(VehicleContractFactory::class)]
class VehicleContract extends Model
{
    use HasUuid, HasFactory;

    protected $fillable = [
        'vehicle_id',
        'owner_id',
        'total_amount',
        'monthly_payment',
        'start_date',
        'end_date',
        'status',
        'notes',
        'contract_months',
        'unlimited_internet',
        'spotify_premium',
        'manager_remuneration',
        // Figés à la création depuis les réglages (2026-09-29), jamais relus ensuite.
        'daily_amount',
        'daily_tax',
        // Le mois où chaque cumul a été atteint (2026-10-12).
        'revenue_reached_month',
        'charges_reached_month',
        // Saisi à la création, à défaut copié des réglages (2026-10-14) ; affichage seul.
        'invested_amount',
    ];

    protected $casts = [
        'total_amount'    => 'decimal:2',
        'invested_amount' => 'decimal:2',
        'monthly_payment' => 'decimal:2',
        'contract_months' => 'integer',
        'unlimited_internet' => 'decimal:2',
        'spotify_premium' => 'decimal:2',
        'manager_remuneration' => 'decimal:2',
        'daily_amount' => 'decimal:2',
        'daily_tax' => 'decimal:2',
        'start_date'      => 'date',
        'end_date'        => 'date',
        'revenue_reached_month' => 'date',
        'charges_reached_month' => 'date',
    ];

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function driverContracts()
    {
        return $this->hasMany(DriverContract::class);
    }

    public function internalAssignments()
    {
        return $this->hasMany(InternalAssignment::class)->orderByDesc('start_date');
    }

    /** Le contrat agent rattaché dont le début n'est pas encore confirmé (2026-12-09). */
    public function provisionalDriverContract()
    {
        return $this->hasOne(DriverContract::class)->where('status', 'active')->whereNull('start_confirmed_at');
    }

    public function activeInternalAssignment()
    {
        return $this->hasOne(InternalAssignment::class)->whereNull('end_date');
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    /** Les versements faits au propriétaire (2026-10-22), annulés compris. */
    public function disbursements()
    {
        return $this->hasMany(OwnerDisbursement::class)->orderByDesc('paid_on')->orderByDesc('created_at');
    }

    /** Les étapes de préparation, dans leur ordre (2026-10-20). */
    public function preparationSteps()
    {
        return $this->hasMany(VehicleContractPreparationStep::class)->orderBy('position');
    }

    public function pauses()
    {
        return $this->hasMany(VehiclePause::class);
    }

    public function remunerationStatements()
    {
        return $this->hasMany(RemunerationStatement::class);
    }

    /**
     * Lit en une requête la date de la dernière fiche validée de plusieurs contrats, pour une liste
     * qui la demanderait ligne par ligne. Seuls les contrats qui ont une fin en ont besoin.
     *
     * @param  iterable<self|null>  $contracts
     */
    public static function loadFinalStatementDates(iterable $contracts): void
    {
        $ended = collect($contracts)->filter(fn (?self $contract) => $contract?->end_date && ! $contract->finalStatementIssuedOnLoaded);
        if ($ended->isEmpty()) {
            return;
        }

        $dates = RemunerationStatement::query()->where('status', 'validated')->whereIn('vehicle_contract_id', $ended->pluck('id')->unique())
            ->groupBy('vehicle_contract_id')
            ->selectRaw('vehicle_contract_id, MAX(COALESCE(issued_on, validated_at::date)) AS final')->toBase()->pluck('final', 'vehicle_contract_id');
        foreach ($ended as $contract) {
            $date = $dates[$contract->id] ?? null;
            $contract->finalStatementIssuedOn = $date ? \Carbon\Carbon::parse($date)->startOfDay() : null;
            $contract->finalStatementIssuedOnLoaded = true;
        }
    }

    // Montant total déjà payé
    /** Retenue par instance : une liste de paiements partage le même contrat chargé. */
    private ?\Carbon\CarbonInterface $finalStatementIssuedOn = null;

    private bool $finalStatementIssuedOnLoaded = false;

    /** La date d'établissement de la dernière fiche validée — celle de `Payment::FINAL_ISSUED_ON_SQL`. */
    public function finalStatementIssuedOn(): ?\Carbon\CarbonInterface
    {
        if (! $this->finalStatementIssuedOnLoaded) {
            $value = $this->remunerationStatements()->where('status', 'validated')
                ->selectRaw('MAX(COALESCE(issued_on, validated_at::date)) AS final')->value('final');
            $this->finalStatementIssuedOn = $value ? \Carbon\Carbon::parse($value)->startOfDay() : null;
            $this->finalStatementIssuedOnLoaded = true;
        }

        return $this->finalStatementIssuedOn;
    }

    public function getTotalPaidAttribute(): float
    {
        // Jusqu'à la date de fin : au-delà, les versements reviennent à l'agence (2026-10-12).
        return (float) $this->payments()->forOwner()->where('status', 'completed')->sum('net_amount');
    }

    /**
     * La réparation du tricycle retenue par les fiches validées (2026-11-09). Le propriétaire
     * ne voit pas ces recettes : son payé, sa progression et son reste les retranchent.
     */
    public function repairWithheld(): float
    {
        return (float) $this->remunerationStatements()->where('status', 'validated')->get()
            ->sum(fn ($statement) => (float) ($statement->figures['repair_deducted'] ?? 0));
    }

    /** Le payé tel que le voit le propriétaire : `total_paid` moins la réparation retenue. */
    public function ownerPaid(): float
    {
        return max(0.0, $this->total_paid - $this->repairWithheld());
    }

    /** @return array{paid: float, remaining: float, progress: int} */
    public function ownerProgress(): array
    {
        $paid = $this->ownerPaid();
        $total = (float) $this->total_amount;

        return [
            'paid' => $paid,
            'remaining' => max(0.0, $total - $paid),
            'progress' => $total > 0 ? (int) min(100, round($paid / $total * 100)) : 0,
        ];
    }

    // Montant restant à payer
    public function getRemainingAmountAttribute(): float
    {
        return max(0, (float) $this->total_amount - $this->total_paid);
    }

    // Surplus si trop payé
    public function getSurplusAttribute(): float
    {
        $diff = (float) $this->total_paid - (float) $this->total_amount;
        return max(0, $diff);
    }

    // Pourcentage remboursé
    public function getProgressPercentageAttribute(): int
    {
        if ($this->total_amount <= 0) return 0;
        return (int) min(100, round(($this->total_paid / $this->total_amount) * 100));
    }

    // ── Charges du contrat ──
    public function getTotalChargesAttribute(): float
    {
        return (float) ($this->unlimited_internet ?? 0)
            + (float) ($this->spotify_premium ?? 0)
            + (float) ($this->manager_remuneration ?? 0);
    }

    /** Les deux cumuls atteints, contrat encore actif : l'admin peut le solder (2026-10-12). */
    public function isReadyToSettle(): bool
    {
        return $this->status === 'active'
            && $this->revenue_reached_month !== null
            && $this->charges_reached_month !== null;
    }

    /** `isReadyToSettle()`, en requête. */
    public function scopeReadyToSettle($query)
    {
        return $query->where('status', 'active')->whereNotNull('revenue_reached_month')->whereNotNull('charges_reached_month');
    }

    // ── Mois écoulés / restants sur le contrat véhicule ──
    public function getMonthsElapsedAttribute(): int
    {
        if (!$this->start_date) {
            return 0;
        }

        $end = $this->end_date ?? now();
        $elapsed = $this->start_date->diffInMonths($end) + 1;

        return min($elapsed, $this->contract_months);
    }

    public function getMonthsRemainingAttribute(): int
    {
        return max(0, $this->contract_months - $this->months_elapsed);
    }

    // ── Montant journalier net, depuis les montants FIGÉS sur le contrat ──
    // ⚠️ Plus d'accesseur `daily_tax` ni `daily_payment` : depuis le 2026-09-29 ce sont des
    // colonnes (`daily_amount`, `daily_tax`), et un accesseur du même nom masquerait la
    // colonne en relisant autre chose.
    public function getDailyNetAmountAttribute(): float
    {
        return (float) ($this->daily_amount ?? 0) - (float) ($this->daily_tax ?? 0);
    }

    // ── Interprétation A : pauses cumulées de TOUS les agents ayant travaillé sur ce contrat ──
    public function getTotalContractDaysAttribute(): int
    {
        if ($this->start_date && $this->end_date) {
            return $this->start_date->diffInDays($this->end_date) + 1;
        }
        return $this->contract_months * 30;
    }

    public function getTotalPauseDaysTakenAttribute(): int
    {
        $driverContractIds = $this->driverContracts()->pluck('id');

        $completed = LeaveRequest::whereIn('driver_contract_id', $driverContractIds)
            ->where('status', 'completed')
            ->sum('effective_days');

        $ongoing = LeaveRequest::whereIn('driver_contract_id', $driverContractIds)
            ->where('status', 'ongoing')
            ->get()
            ->sum(fn($lr) => LeaveRequest::countBusinessDays($lr->start_date, now()));

        return (int) ($completed + $ongoing);
    }

    public function getRemainingContractDaysAttribute(): int
    {
        return max(0, $this->total_contract_days - $this->total_pause_days_taken);
    }

    public function getPauseUsagePercentageAttribute(): int
    {
        if ($this->total_contract_days <= 0) return 0;
        return (int) min(100, round(($this->total_pause_days_taken / $this->total_contract_days) * 100));
    }

    // ── Date de fin ajustée par le cumul des pauses (tous agents), jours ouvrés uniquement ──
    public function getPlannedEndDateAttribute(): ?Carbon
    {
        if (!$this->start_date || !$this->contract_months) {
            return null;
        }

        return $this->start_date->copy()->addMonths($this->contract_months)->subDay();
    }

    public function getExtendedEndDateAttribute(): ?Carbon
    {
        if (!$this->planned_end_date) {
            return null;
        }
        return LeaveRequest::addBusinessDays($this->planned_end_date, $this->total_pause_days_taken);
    }
}
