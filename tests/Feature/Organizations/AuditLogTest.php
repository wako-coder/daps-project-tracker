<?php

namespace Tests\Feature\Organizations;

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Support\Audit;
use App\Support\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = $this->onPlan(Organization::factory()->create(), 'business');
        $this->owner = $this->addMember($this->organization, User::factory()->create(), Role::Owner);
    }

    private function url(string $path = ''): string
    {
        return "/orgs/{$this->organization->id}{$path}";
    }

    /** @return list<string> */
    private function actions(): array
    {
        return AuditEvent::where('organization_id', $this->organization->id)->orderBy('id')->pluck('action')->all();
    }

    public function test_changes_to_members_projects_and_tasks_are_recorded_with_who_did_them(): void
    {
        $colleague = User::factory()->create();
        $this->actingAs($this->owner);

        $this->post($this->url('/members'), ['email' => $colleague->email, 'role' => 'member']);
        $this->put($this->url("/members/{$colleague->id}"), ['role' => 'admin']);
        $this->post($this->url('/projects'), ['name' => 'Bole Office', 'budget' => '1000']);
        $project = Project::sole();
        $this->put($this->url("/projects/{$project->id}"), ['name' => 'Bole Office', 'budget' => '2500.50']);
        $this->post($this->url("/projects/{$project->id}/tasks"), ['title' => 'Survey', 'estimated_cost' => '100', 'status' => 'todo', 'priority' => 'high']);
        $task = $project->tasks()->sole();
        $this->put($this->url("/projects/{$project->id}/tasks/{$task->id}"), ['title' => 'Survey', 'estimated_cost' => '100', 'status' => 'done', 'priority' => 'high']);
        $this->delete($this->url("/projects/{$project->id}/tasks/{$task->id}"));
        $this->delete($this->url("/members/{$colleague->id}"));

        $this->assertSame([
            'member.added', 'member.role_changed', 'project.created', 'project.updated', 'budget.revised',
            'task.created', 'task.updated', 'task.deleted', 'member.removed',
        ], $this->actions());

        $this->assertSame([$this->owner->id], AuditEvent::distinct()->pluck('actor_id')->all());

        $this->assertSame(['role' => ['member', 'admin']], AuditEvent::where('action', 'member.role_changed')->sole()->changes);
        $this->assertSame(['budget_santim' => [100000, 250050]], AuditEvent::where('action', 'project.updated')->sole()->changes);
        $this->assertSame(['status' => ['todo', 'done']], AuditEvent::where('action', 'task.updated')->sole()->changes);

        $taskEvent = AuditEvent::where('action', 'task.deleted')->sole();
        $this->assertSame(['Survey', $project->id], [$taskEvent->subject_label, $taskEvent->project_id]);
    }

    public function test_saving_without_changing_anything_records_nothing(): void
    {
        $this->actingAs($this->owner);
        $this->post($this->url('/projects'), ['name' => 'Bole Office', 'budget' => '1000']);
        $project = Project::sole();

        $this->put($this->url("/projects/{$project->id}"), ['name' => 'Bole Office', 'budget' => '1000']);
        $this->put($this->url("/members/{$this->owner->id}"), ['role' => 'admin']);

        $this->assertSame(['project.created'], $this->actions());
    }

    public function test_secrets_are_never_written_to_the_log(): void
    {
        $event = Tenant::run($this->organization, fn () => Audit::record($this->organization, 'test.secret', null, ['password' => 'x', 'token_hash' => 'y', 'role' => 'admin']));

        $this->assertSame(['role' => 'admin'], $event->changes);
    }

    public function test_the_log_can_only_be_added_to(): void
    {
        $event = Audit::record($this->organization, 'test.event');

        foreach ([
            fn () => DB::table('audit_events')->where('id', $event->id)->update(['action' => 'rewritten']),
            fn () => DB::table('audit_events')->where('id', $event->id)->delete(),
        ] as $attempt) {
            try {
                DB::transaction($attempt);
                $this->fail('The audit log accepted a change.');
            } catch (QueryException $exception) {
                $this->assertSame('42501', $exception->getCode());
            }
        }

        $this->assertSame('test.event', $event->fresh()->action);
    }

    public function test_owners_and_admins_can_read_filter_and_export_the_log(): void
    {
        $colleague = $this->addMember($this->organization, User::factory()->create(['name' => 'Dawit Bekele']), Role::Admin);
        $this->actingAs($this->owner)->post($this->url('/projects'), ['name' => 'Bole Office', 'budget' => '1000']);
        $this->actingAs($colleague)->post($this->url('/projects'), ['name' => '=cmd|calc', 'budget' => '5']);

        $this->get($this->url('/settings/audit-log'))->assertOk()->assertSee('project.created')->assertSee('Bole Office');

        $this->get($this->url("/settings/audit-log?actor={$colleague->id}"))->assertOk()->assertSee('=cmd|calc')->assertDontSee('Bole Office');
        $this->get($this->url('/settings/audit-log?action=member.'))->assertOk()->assertSee('Nothing recorded for this filter.');
        $this->get($this->url('/settings/audit-log?from=not-a-date'))->assertSessionHasErrors('from');

        $response = $this->get($this->url('/settings/audit-log?export=csv'))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');

        // As in production: by the time the file is streamed, no tenant is set.
        Tenant::clear();
        $csv = $response->streamedContent();
        Tenant::enableBypass();

        $this->assertStringContainsString('project.created', $csv);
        $this->assertStringContainsString('Bole Office', $csv);
        // A name that looks like a spreadsheet formula is neutralised.
        $this->assertStringContainsString("'=cmd|calc", $csv);
    }

    public function test_the_log_never_shows_another_organizations_events(): void
    {
        $otherOwner = User::factory()->create();
        $other = Organization::factory()->create();
        $this->addMember($other, $otherOwner, Role::Owner);
        $this->actingAs($otherOwner)->post("/orgs/{$other->id}/projects", ['name' => 'Secret Other Project', 'budget' => '1']);

        $this->actingAs($this->owner)->get($this->url('/settings/audit-log'))->assertOk()->assertDontSee('Secret Other Project');
        $this->get("/orgs/{$other->id}/settings/audit-log")->assertNotFound();
        $this->assertStringNotContainsString('Secret Other Project', $this->get($this->url('/settings/audit-log?export=csv'))->streamedContent());
    }
}
