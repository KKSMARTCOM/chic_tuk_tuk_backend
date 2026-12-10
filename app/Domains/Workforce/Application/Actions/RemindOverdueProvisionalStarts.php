<?php

namespace App\Domains\Workforce\Application\Actions;

use App\Domains\Workforce\Application\Notifications\WorkforceNotifications;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Shared\Support\BeninDate;

/**
 * Prévient les administrateurs, un rappel par contrat, de chaque début d'agent prévu
 * avant aujourd'hui (date du Bénin) et toujours pas confirmé. Repasse chaque matin tant
 * que le début n'est ni confirmé, ni reporté, ni le contrat supprimé.
 */
final class RemindOverdueProvisionalStarts
{
    public function __construct(private readonly WorkforceNotifications $notifier) {}

    /** Rend le nombre de rappels envoyés. */
    public function __invoke(): int
    {
        $contracts = DriverContract::query()
            ->where('status', 'active')
            ->whereNull('start_confirmed_at')
            ->whereDate('start_date', '<', BeninDate::today())
            ->with(['vehicle', 'driver.user'])
            ->orderBy('start_date')
            ->get();

        $contracts->each(fn (DriverContract $contract) => $this->notifier->provisionalStartOverdue($contract));

        return $contracts->count();
    }
}
