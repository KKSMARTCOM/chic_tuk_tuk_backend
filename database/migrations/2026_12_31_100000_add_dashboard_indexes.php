<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les index que lit le tableau de bord de l'administration (et les listes au passage) : ces tables
 * n'avaient que leurs clés, PostgreSQL n'indexant pas de lui-même les clés étrangères.
 */
return new class extends Migration
{
    private const INDEXES = [
        'payments' => [
            ['payment_type', 'status', 'payment_date'],
            ['driver_contract_id', 'payment_date'],
            ['vehicle_contract_id', 'status'],
        ],
        'bookings' => [
            ['status', 'completed_at'],
            ['pickup_date', 'status'],
            ['parent_booking_id'],
            ['driver_id', 'status'],
        ],
        'commissions' => [['driver_id', 'status']],
        'vehicle_pauses' => [['vehicle_id', 'end_date'], ['vehicle_contract_id']],
        'leave_requests' => [['driver_contract_id', 'status']],
        'driver_contracts' => [['vehicle_contract_id', 'status']],
        'vehicle_contracts' => [['vehicle_id', 'status']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, fn (Blueprint $blueprint) => array_map(fn (array $columns) => $blueprint->index($columns), $indexes));
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, fn (Blueprint $blueprint) => array_map(fn (array $columns) => $blueprint->dropIndex($columns), $indexes));
        }
    }
};
