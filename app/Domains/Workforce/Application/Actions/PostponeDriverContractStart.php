<?php

namespace App\Domains\Workforce\Application\Actions;

use App\Domains\Fleet\Application\Notifications\FleetNotifications;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Shared\Http\ApiException;
use App\Shared\Support\BeninDate;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Reporter la date de début prévue d'un contrat agent provisoire (2026-12-09). */
final class PostponeDriverContractStart
{
    public function __construct(private readonly FleetNotifications $notifier) {}

    public function __invoke(DriverContract $contract, string $startDate): DriverContract
    {
        $contract = DB::transaction(function () use ($contract, $startDate) {
            $contract = DriverContract::query()->lockForUpdate()->findOrFail($contract->id);
            if (! $contract->isProvisional()) {
                throw new ApiException(409, 'DRIVER_CONTRACT_ALREADY_STARTED', 'Le début effectif de ce contrat est déjà confirmé.');
            }
            if (Carbon::parse($startDate)->startOfDay()->lt(BeninDate::startOfToday())) {
                throw ValidationException::withMessages(['start_date' => 'La nouvelle date prévue ne peut pas être passée.']);
            }
            if ($contract->start_date?->toDateString() === Carbon::parse($startDate)->toDateString()) {
                throw ValidationException::withMessages(['start_date' => 'Le début est déjà prévu à cette date.']);
            }

            $contract->update(['start_date' => Carbon::parse($startDate)->toDateString()]);

            return $contract->refresh();
        });

        $this->notifier->agentArrivalPostponed($contract);

        return $contract;
    }
}
