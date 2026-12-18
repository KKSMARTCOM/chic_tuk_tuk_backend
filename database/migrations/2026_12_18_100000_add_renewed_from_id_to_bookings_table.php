<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le renouvellement d'un abonnement (2026-12-18) : le nouvel abonnement désigne celui qu'il
 * reconduit. Unique : un abonnement ne se renouvelle qu'une fois, même sur deux clics simultanés.
 * Supprimer le nouveau rend l'ancien renouvelable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->uuid('renewed_from_id')->nullable()->unique()->after('parent_booking_id');
            $table->foreign('renewed_from_id')->references('id')->on('bookings')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropForeign(['renewed_from_id']);
            $table->dropColumn('renewed_from_id');
        });
    }
};
