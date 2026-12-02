<?php

namespace Tests\Feature\Organizations;

use App\Support\ScheduledJobs;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The recurring jobs on a host without a scheduler: an hourly trigger runs what is due, once. */
class ScheduledJobsTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_job_runs_once_per_period_however_often_the_trigger_fires(): void
    {
        $hourly = ['notifications:digest', 'reports:prune-exports', 'auth:clear-resets'];

        // 02:07 UTC: the 01:30 job is due, the later daily ones are not yet.
        $first = ScheduledJobs::runDue(CarbonImmutable::parse('2027-01-04 02:07:00', 'UTC'));
        $this->assertSame(['organizations:purge', ...$hourly], $first);

        // Fired again in the same hour: nothing more.
        $this->assertSame([], ScheduledJobs::runDue(CarbonImmutable::parse('2027-01-04 02:20:00', 'UTC')));

        // 05:07: the five daily jobs since 02:30 and the hourly ones; the 01:30 job already ran today.
        $this->assertSame(['billing:expire', 'tasks:recur', 'budget:check-alerts', 'notifications:due-reminders', 'queue:prune-failed --hours=168', ...$hourly],
            ScheduledJobs::runDue(CarbonImmutable::parse('2027-01-04 05:07:00', 'UTC')));

        // The next day at 02:07 the 01:30 job is due again.
        $this->assertContains('organizations:purge', ScheduledJobs::runDue(CarbonImmutable::parse('2027-01-05 02:07:00', 'UTC')));
    }

    public function test_the_trigger_url_needs_the_secret_and_is_off_without_one(): void
    {
        $this->postJson('/api/internal/run-scheduled-jobs')->assertNotFound();

        config(['tracker.schedule_trigger_token' => 'a-long-secret']);
        $this->postJson('/api/internal/run-scheduled-jobs', [], ['Authorization' => 'Bearer wrong'])->assertNotFound();
        $this->postJson('/api/internal/run-scheduled-jobs', [], ['Authorization' => 'Bearer a-long-secret'])
            ->assertOk()->assertJsonFragment(['notifications:digest']);
    }
}
