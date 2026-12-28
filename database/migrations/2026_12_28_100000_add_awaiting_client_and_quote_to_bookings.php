<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le devis d'une réservation (2026-12-28).
 *
 * - le statut `awaiting_client` (« En attente du client ») s'ajoute à la contrainte de `status` ;
 * - le fichier du devis et sa date : les deux nuls, aucun devis ; la date seule, un fichier effacé.
 */
return new class extends Migration
{
    private const STATUSES_BEFORE = ['pending', 'confirmed', 'in_progress', 'completed', 'cancelled', 'expired', 'missed'];

    public function up(): void
    {
        $this->replaceStatusConstraint([...self::STATUSES_BEFORE, 'awaiting_client']);

        Schema::table('bookings', function (Blueprint $table) {
            $table->string('quote_path')->nullable();
            $table->timestamp('quote_generated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['quote_path', 'quote_generated_at']);
        });

        // Jamais « En attente » : les agents verraient des courses que le client n'a pas confirmées.
        DB::table('bookings')->where('status', 'awaiting_client')->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        $this->replaceStatusConstraint(self::STATUSES_BEFORE);
    }

    private function replaceStatusConstraint(array $statuses): void
    {
        $list = implode(', ', array_map(fn ($s) => "'{$s}'", $statuses));

        DB::statement('ALTER TABLE bookings DROP CONSTRAINT IF EXISTS bookings_status_check');
        DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_status_check CHECK (status IN ({$list}))");
    }
};
