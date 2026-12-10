<?php

namespace App\Console\Commands;

use App\Domains\Workforce\Application\Actions\RemindOverdueProvisionalStarts;
use Illuminate\Console\Command;

/** Le rappel du matin : les débuts d'agent prévus et passés, à confirmer ou à reporter. */
class RemindOverdueProvisionalStartsCommand extends Command
{
    protected $signature = 'app:remind-overdue-provisional-starts';

    protected $description = 'Rappelle aux administrateurs les débuts d\'agent prévus et non confirmés';

    public function handle(RemindOverdueProvisionalStarts $remind): int
    {
        $count = $remind();
        $this->info("{$count} début(s) d'agent à confirmer rappelé(s).");

        return self::SUCCESS;
    }
}
