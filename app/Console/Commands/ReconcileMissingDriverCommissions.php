<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\Commission;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReconcileMissingDriverCommissions extends Command
{
    protected $signature = 'finance:reconcile-missing-commissions {--apply : Create the missing commission rows}';

    protected $description = 'Preview completed bookings with no commission row; pass --apply to create them';

    public function handle(): int
    {
        $bookings = $this->candidates();

        if ($bookings->isEmpty()) {
            $this->info('Aucune course terminée ne nécessite de commission.');

            return self::SUCCESS;
        }

        $this->table(
            ['Course', 'Agent', 'Terminée le', 'Commission'],
            $bookings->map(fn (Booking $booking) => [
                $booking->booking_number,
                $booking->driver?->user?->name ?? 'Agent absent',
                $booking->completed_at?->toDateString() ?? 'Date absente',
                number_format((float) $booking->commission, 0, ',', ' ').' FCFA',
            ])->all(),
        );

        $total = (float) $bookings->sum('commission');
        $this->info(sprintf(
            '%d course(s), pour un total de %s FCFA.',
            $bookings->count(),
            number_format($total, 0, ',', ' ')
        ));

        if (! $this->option('apply')) {
            $this->comment('Aucune écriture effectuée. Relancez avec --apply pour créer les commissions listées.');

            return self::SUCCESS;
        }

        [$created, $skipped] = $this->apply($bookings);

        $this->info("{$created} commission(s) créée(s).");
        if ($skipped > 0) {
            $this->warn("{$skipped} course(s) ignorée(s) : données modifiées, agent/date manquants ou commission déjà créée.");
        }

        return self::SUCCESS;
    }

    /** @return Collection<int, Booking> */
    private function candidates(): Collection
    {
        return Booking::query()
            ->where('status', 'completed')
            ->where('commission', '>', 0)
            ->whereNotExists(fn (QueryBuilder $query) => $query
                ->selectRaw('1')
                ->from('commissions')
                ->whereColumn('commissions.booking_id', 'bookings.id'))
            ->with('driver.user')
            ->orderBy('completed_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Recheck each booking under a row lock so repeated or concurrent runs cannot
     * create duplicate commission entries.
     *
     * @param  Collection<int, Booking>  $bookings
     * @return array{int, int}
     */
    private function apply(Collection $bookings): array
    {
        return DB::transaction(function () use ($bookings): array {
            $created = 0;
            $skipped = 0;

            foreach ($bookings as $candidate) {
                $booking = Booking::query()->lockForUpdate()->find($candidate->id);

                if (
                    ! $booking
                    || $booking->status !== 'completed'
                    || (float) $booking->commission <= 0
                    || ! $booking->driver_id
                    || ! $booking->completed_at
                    || Commission::query()->where('booking_id', $booking->id)->exists()
                ) {
                    $skipped++;

                    continue;
                }

                Commission::create([
                    'driver_id' => $booking->driver_id,
                    'booking_id' => $booking->id,
                    'amount' => $booking->commission,
                    'status' => 'active',
                    'date' => $booking->completed_at->toDateString(),
                ]);
                $created++;
            }

            return [$created, $skipped];
        });
    }
}
