<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Models\Project;
use App\Support\Budget\BudgetAlerts;
use App\Support\Organizations\DashboardData;
use App\Support\Tenant;
use Illuminate\Console\Command;

/**
 * The nightly safety net for budget alerts. Approving an expense already
 * checks its project; this catches whatever changed another way (a budget
 * lowered, a correction, an approval whose notification failed). Works through
 * one organization at a time, inside that organization's tenant context, and
 * is safe to run twice: an alert is sent once per threshold and budget version.
 */
class CheckBudgetAlerts extends Command
{
    protected $signature = 'budget:check-alerts';

    protected $description = 'Send the 80% and 100% budget alerts that have not been sent yet';

    public function handle(): int
    {
        $sent = 0;

        Organization::query()->orderBy('id')->each(function (Organization $organization) use (&$sent) {
            $sent += Tenant::run($organization, fn () => $this->check($organization));
        });

        $this->info("Sent {$sent} budget alerts.");

        return self::SUCCESS;
    }

    private function check(Organization $organization): int
    {
        $sent = 0;

        DashboardData::open(Project::query())
            ->where('organization_id', $organization->getKey())
            ->where('budget_santim', '>', 0)
            ->chunkById(200, function ($projects) use (&$sent) {
                foreach ($projects as $project) {
                    // One notification goes out per project, for the highest level newly reached.
                    $sent += BudgetAlerts::check($project) === [] ? 0 : 1;
                }
            });

        return $sent;
    }
}
