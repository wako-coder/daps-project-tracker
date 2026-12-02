<?php

namespace App\Console\Commands;

use App\Support\ScheduledJobs;
use Illuminate\Console\Command;

/** Runs the recurring jobs that are due, for hosts without a scheduler process. See App\Support\ScheduledJobs. */
class RunDueJobs extends Command
{
    protected $signature = 'schedule:due';

    protected $description = 'Run the recurring jobs that are due and have not run yet';

    public function handle(): int
    {
        $ran = ScheduledJobs::runDue();
        $this->info($ran === [] ? 'Nothing was due.' : 'Ran: '.implode(', ', $ran));

        return self::SUCCESS;
    }
}
