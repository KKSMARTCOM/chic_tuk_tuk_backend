<?php

use App\Domains\Booking\Domain\Enums\WeekDays;
use App\Domains\Booking\Domain\Rules\CirculationDays;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Les jours de circulation d'un abonnement en liste (2026-12-17) : dimanche = 0 … samedi = 6,
 * rangés du lundi au dimanche. Chaque réservation qui a un code `week_days` reçoit la liste de
 * ce code ; `week_days` reste, tenu en accord par le modèle, le temps que les fronts lisent la
 * liste.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->json('circulation_days')->nullable()->after('week_days');
        });

        $this->backfill();
    }

    /** Remplit la liste des lignes qui n'ont encore que leur code. */
    public function backfill(): void
    {
        foreach (WeekDays::cases() as $preset) {
            DB::table('bookings')
                ->where('week_days', $preset->value)
                ->whereNull('circulation_days')
                ->update(['circulation_days' => json_encode(CirculationDays::from($preset->value)->days())]);
        }
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('circulation_days');
        });
    }
};
