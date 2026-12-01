<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignUuid('subscription_booking_id')
                ->nullable()
                ->after('driver_id')
                ->constrained('bookings')
                ->nullOnDelete();
            $table->index(['driver_id', 'payment_type', 'subscription_booking_id', 'status'], 'payments_driver_subscription_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex('payments_driver_subscription_status_index');
            $table->dropConstrainedForeignId('subscription_booking_id');
        });
    }
};
