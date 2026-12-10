<?php

namespace App\Domains\Finance\Domain\Models;

use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Shared\Domain\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;

class Commission extends Model
{
    use HasUuid, Notifiable, HasFactory;

    protected $fillable = [
        'driver_id',
        'booking_id',
        'amount',
        'date',
        'status',
    ];

    protected $casts = [
        'date' => 'date',
        'amount' => 'decimal:2',
    ];

    public function driver()
    {
        return $this->belongsTo(Driver::class);
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }
}
