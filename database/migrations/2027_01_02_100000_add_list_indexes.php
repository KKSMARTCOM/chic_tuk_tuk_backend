<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les tris des réservations et des paiements lisaient la table entière pour en rendre vingt-cinq
 * lignes : de 14 à 20 ms, contre 0,2 ms avec ces index.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', fn (Blueprint $table) => $table->index('created_at'));
        Schema::table('payments', fn (Blueprint $table) => $table->index(['payment_date', 'created_at']));
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $table) => $table->dropIndex(['created_at']));
        Schema::table('payments', fn (Blueprint $table) => $table->dropIndex(['payment_date', 'created_at']));
    }
};
