<?php

namespace App\Domains\Fleet\Domain\Models;

use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Shared\Domain\HasUuid;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[UseFactory(VehicleFactory::class)]
class Vehicle extends Model
{
    use HasUuid, HasFactory;

    protected $fillable = [
        'owner_id',
        'vehicle_number',
        'vehicle_type',
        'is_active',
        'notes',
    ];

    protected $casts = ['is_active' => 'boolean'];

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function vehicleContracts()
    {
        return $this->hasMany(VehicleContract::class);
    }

    public function activeVehicleContract()
    {
        return $this->hasOne(VehicleContract::class)->where('status', 'active');
    }

    /** Le contrat vivant : actif, ou en attente de son premier agent (2026-10-09). */
    public function liveVehicleContract()
    {
        return $this->hasOne(VehicleContract::class)->whereIn('status', ['active', 'pending']);
    }

    /**
     * Le contrat qui porte les pauses du véhicule : l'actif, ou le contrat soldé sur lequel
     * l'agent roule encore jusqu'au bout du sien (2026-10-12).
     */
    public function pausableVehicleContract(): ?VehicleContract
    {
        if ($this->activeVehicleContract) {
            return $this->activeVehicleContract;
        }
        $settled = $this->activeDriverContract?->vehicleContract;

        return $settled?->status === 'completed' ? $settled : null;
    }

    /** Le dernier contrat soldé : le véhicule de son propriétaire une fois le contrat fini (2026-10-12). */
    public function settledVehicleContract()
    {
        // ⚠️ Pas `latestOfMany()` : il départage par `MAX(id)`, que PostgreSQL refuse sur un UUID.
        return $this->hasOne(VehicleContract::class)->where('status', 'completed')->orderByDesc('end_date');
    }

    public function driverContracts()
    {
        return $this->hasMany(DriverContract::class);
    }

    public function activeDriverContract()
    {
        return $this->hasOne(DriverContract::class)->where('status', 'active');
    }

    public function pauses()
    {
        return $this->hasMany(VehiclePause::class);
    }

    public function activePause()
    {
        return $this->hasOne(VehiclePause::class)->whereNull('end_date');
    }

    public function isOnPause(): bool
    {
        return $this->activePause()->exists();
    }

    // Nombre total de jours de pause du véhicule
    public function getTotalPauseDaysAttribute(): int
    {
        return $this->pauses()
            ->whereNotNull('end_date')
            ->get()
            ->sum(function ($pause) {
                return $pause->start_date->diffInDays($pause->end_date);
            });
    }
}
