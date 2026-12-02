<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Support\Billing\Billing;
use App\Support\Tenant;
use Illuminate\Console\Command;

class ExpireSubscriptions extends Command
{
    protected $signature = 'billing:expire';

    protected $description = 'Move on the subscriptions whose trial or paid period has ended';

    public function handle(): int
    {
        $changed = 0;

        // One organization at a time, each inside its own tenant.
        Organization::query()->each(function (Organization $organization) use (&$changed) {
            $changed += Tenant::run($organization, fn () => Billing::expire($organization));
        });

        $this->info("Updated {$changed} subscriptions.");

        return self::SUCCESS;
    }
}
