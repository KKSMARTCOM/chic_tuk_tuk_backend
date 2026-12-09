<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La date de début d'un contrat agent est provisoire tant que son début effectif n'est pas
 * confirmé (2026-12-09) : `start_confirmed_at` nul. Les contrats existants ont tous commencé :
 * ils sont confirmés à leur création.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('driver_contracts', function (Blueprint $table) {
            $table->timestamp('start_confirmed_at')->nullable()->after('start_date');
        });

        DB::table('driver_contracts')->update(['start_confirmed_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('driver_contracts', function (Blueprint $table) {
            $table->dropColumn('start_confirmed_at');
        });
    }
};
