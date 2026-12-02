<?php

namespace Tests\Feature\Budget;

use App\Enums\ProjectStatus;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Tests\TestCase;

/** The nightly safety net that sends budget alerts nobody was told about yet. */
class BudgetAlertsCommandTest extends TestCase
{
    use RefreshDatabase;

    /** Run the command as the scheduler does: with no tenant and no bypass. */
    private function runCommand(string $expectedOutput): void
    {
        Tenant::clear();

        try {
            $this->artisan('budget:check-alerts')->expectsOutput($expectedOutput)->assertSuccessful();
        } finally {
            Tenant::enableBypass();
        }
    }

    private function project(Organization $organization, int $budget, int $spent, array $attributes = []): Project
    {
        $project = Project::factory()->for($organization)->create(['budget_santim' => $budget] + $attributes);
        // Created directly, not through the workflow: nothing has checked this project yet.
        Expense::factory()->for($project)->approved()->create(['amount_santim' => $spent]);

        return $project;
    }

    private function alerts(Project $project): array
    {
        return DB::table('budget_alerts')->where('project_id', $project->id)->orderBy('threshold')->pluck('threshold')->all();
    }

    private function notified(User $user): int
    {
        return $user->notifications()->where('data->event', 'budget_alert')->count();
    }

    public function test_the_command_is_scheduled_daily(): void
    {
        $event = collect(Schedule::events())->first(fn ($event) => str_contains($event->command, 'budget:check-alerts'));

        $this->assertNotNull($event);
        $this->assertSame('30 3 * * *', $event->expression);
    }

    public function test_it_alerts_in_every_organization_once_and_skips_archived_and_unbudgeted_projects(): void
    {
        $almaz = User::factory()->create();
        $bekele = User::factory()->create();
        $entoto = $this->organizationWith($almaz);
        $bole = $this->organizationWith($bekele);

        $warning = $this->project($entoto, 1_000_00, 850_00);
        $fine = $this->project($entoto, 1_000_00, 799_99);
        $archived = $this->project($entoto, 1_000_00, 950_00, ['status' => ProjectStatus::Archived, 'archived_at' => now()]);
        $stale = $this->project($entoto, 1_000_00, 950_00, ['archived_at' => now()]);
        $unbudgeted = $this->project($entoto, 0, 500_00);
        $over = $this->project($bole, 2_000_00, 2_000_01);

        $this->runCommand('Sent 2 budget alerts.');

        $this->assertSame([80], $this->alerts($warning));
        $this->assertSame([80, 100], $this->alerts($over));

        foreach ([$fine, $archived, $stale, $unbudgeted] as $skipped) {
            $this->assertSame([], $this->alerts($skipped));
        }

        // Each organization's admin hears about their own project only.
        $this->assertSame(1, $this->notified($almaz));
        $this->assertSame(1, $this->notified($bekele));
        $this->assertSame($warning->id, $almaz->notifications()->sole()->data['project_id']);
        $this->assertSame($over->id, $bekele->notifications()->sole()->data['project_id']);

        // Running it again sends nothing new.
        $this->runCommand('Sent 0 budget alerts.');

        $this->assertSame(3, DB::table('budget_alerts')->count());
        $this->assertSame(1, $this->notified($almaz));
        $this->assertSame(1, $this->notified($bekele));

        // Until something changes: the first project now reaches 100%.
        Expense::factory()->for($warning)->approved()->create(['amount_santim' => 150_00]);

        $this->runCommand('Sent 1 budget alerts.');

        $this->assertSame([80, 100], $this->alerts($warning));
        $this->assertSame(2, $this->notified($almaz));
        $this->assertSame(1, $this->notified($bekele));
    }

    public function test_it_leaves_the_tenant_context_as_it_found_it(): void
    {
        $this->project(Organization::factory()->create(), 1_000_00, 900_00);

        Tenant::clear();
        $this->artisan('budget:check-alerts')->assertSuccessful();

        $this->assertNull(Tenant::id());
        $this->assertFalse(Tenant::bypassing());

        Tenant::enableBypass();
    }
}
