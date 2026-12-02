<?php

namespace Tests\Feature\Organizations;

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrganizationRolesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $admin;

    private User $member;

    private User $viewer;

    private Project $project;

    private Task $task;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create(['name' => 'Entoto Builders']);
        $this->owner = $this->addMember($this->organization, User::factory()->create(['password' => 'owner-password']), Role::Owner);
        $this->admin = $this->addMember($this->organization, User::factory()->create(), Role::Admin);
        $this->member = $this->addMember($this->organization, User::factory()->create(), Role::Member);
        $this->viewer = $this->addMember($this->organization, User::factory()->create(), Role::Viewer);
        $this->project = Project::factory()->for($this->organization)->create();
        $this->task = Task::factory()->for($this->project)->create();
    }

    private function url(string $path = ''): string
    {
        return "/orgs/{$this->organization->id}{$path}";
    }

    public function test_a_viewer_can_read_everything_and_change_nothing(): void
    {
        $this->actingAs($this->viewer);
        $project = $this->url("/projects/{$this->project->id}");

        $this->get($this->url())->assertOk()->assertDontSee('Add a member');
        $this->get($project)->assertOk()->assertSee($this->task->title)->assertDontSee('Add a task');

        $this->post("{$project}/tasks", ['title' => 'X', 'estimated_cost' => '1', 'status' => 'todo', 'priority' => 'low'])->assertForbidden();
        $this->get("{$project}/tasks/{$this->task->id}/edit")->assertForbidden();
        $this->put("{$project}/tasks/{$this->task->id}", ['title' => 'X', 'estimated_cost' => '1', 'status' => 'done', 'priority' => 'low'])->assertForbidden();
        $this->delete("{$project}/tasks/{$this->task->id}")->assertForbidden();
        $this->post($this->url('/projects'), ['name' => 'X', 'budget' => '1'])->assertForbidden();
        $this->get($this->url('/settings'))->assertForbidden();
        $this->get($this->url('/settings/audit-log'))->assertForbidden();

        $this->assertModelExists($this->task);
        $this->assertSame(1, $this->project->tasks()->count());
    }

    public function test_only_the_owner_can_transfer_ownership_or_delete_the_organization(): void
    {
        foreach ([$this->admin, $this->member, $this->viewer] as $user) {
            $this->actingAs($user)->post($this->url('/settings/transfer-ownership'), ['user_id' => $user->id, 'password' => 'password'])->assertForbidden();
            $this->actingAs($user)->delete($this->url(), ['password' => 'password', 'confirm_name' => 'Entoto Builders'])->assertForbidden();
        }

        $this->assertSame(Role::Owner, $this->owner->roleIn($this->organization));
        $this->assertModelExists($this->organization);
    }

    public function test_an_admin_manages_settings_but_does_not_see_the_danger_zone(): void
    {
        $this->actingAs($this->admin)->get($this->url('/settings'))->assertOk()->assertDontSee('Danger zone');
        $this->actingAs($this->owner)->get($this->url('/settings'))->assertOk()->assertSee('Danger zone');
    }

    public function test_the_owner_cannot_be_demoted_or_removed_and_the_role_cannot_be_handed_out(): void
    {
        $this->actingAs($this->admin);

        $this->put($this->url("/members/{$this->owner->id}"), ['role' => 'member'])->assertSessionHasErrors('member');
        $this->delete($this->url("/members/{$this->owner->id}"))->assertSessionHasErrors('member');
        $this->put($this->url("/members/{$this->member->id}"), ['role' => 'owner'])->assertSessionHasErrors('role');
        $this->post($this->url('/members'), ['email' => User::factory()->create()->email, 'role' => 'owner'])->assertSessionHasErrors('role');

        $this->assertSame(Role::Owner, $this->owner->roleIn($this->organization));
        $this->assertSame(Role::Member, $this->member->roleIn($this->organization));
    }

    public function test_the_database_refuses_a_second_owner(): void
    {
        $this->expectException(QueryException::class);

        DB::table('organization_user')
            ->where('organization_id', $this->organization->id)
            ->where('user_id', $this->admin->id)
            ->update(['role' => 'owner']);
    }

    public function test_the_owner_can_transfer_ownership_to_a_member_and_becomes_an_admin(): void
    {
        $this->actingAs($this->owner);
        $url = $this->url('/settings/transfer-ownership');

        $this->post($url, ['user_id' => $this->member->id, 'password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post($url, ['user_id' => User::factory()->create()->id, 'password' => 'owner-password'])->assertStatus(422);
        $this->post($url, ['user_id' => $this->owner->id, 'password' => 'owner-password'])->assertStatus(422);
        $this->assertSame(Role::Owner, $this->owner->roleIn($this->organization));

        $this->post($url, ['user_id' => $this->member->id, 'password' => 'owner-password'])->assertRedirect($this->url());

        $this->assertSame(Role::Owner, $this->member->roleIn($this->organization));
        $this->assertSame(Role::Admin, $this->owner->roleIn($this->organization));
        $this->assertSame(1, $this->organization->users()->wherePivot('role', 'owner')->count());

        $event = AuditEvent::where('action', 'organization.ownership_transferred')->sole();
        $this->assertSame($this->owner->id, $event->actor_id);
        $this->assertSame($this->member->email, $event->subject_label);
    }

    public function test_settings_can_be_updated_and_bad_values_are_rejected(): void
    {
        $this->actingAs($this->admin);

        $this->put($this->url('/settings'), ['name' => '', 'currency' => 'XXX', 'timezone' => 'Mars/Olympus', 'locale' => 'xx'])
            ->assertSessionHasErrors(['name', 'currency', 'timezone', 'locale']);

        $this->put($this->url('/settings'), ['name' => 'Entoto Construction', 'currency' => 'USD', 'timezone' => 'Africa/Nairobi', 'locale' => 'am'])
            ->assertSessionHasNoErrors();

        $this->organization->refresh();
        $this->assertSame(['Entoto Construction', 'USD', 'Africa/Nairobi', 'am'], [$this->organization->name, $this->organization->currency, $this->organization->timezone, $this->organization->locale]);

        $event = AuditEvent::where('action', 'organization.updated')->sole();
        $this->assertSame(['Entoto Builders', 'Entoto Construction'], $event->changes['name']);
    }

    public function test_deleting_an_organization_needs_its_name_and_the_password_and_hides_it_from_everyone(): void
    {
        $this->actingAs($this->owner);

        $this->delete($this->url(), ['password' => 'owner-password', 'confirm_name' => 'wrong name'])->assertSessionHasErrors('confirm_name');
        $this->delete($this->url(), ['password' => 'wrong', 'confirm_name' => 'Entoto Builders'])->assertSessionHasErrors('password');
        $this->assertNull($this->organization->fresh()->deleted_at);

        $this->delete($this->url(), ['password' => 'owner-password', 'confirm_name' => 'Entoto Builders'])->assertRedirect('/orgs');

        $this->assertSoftDeleted($this->organization);
        $this->get('/orgs')->assertOk()->assertSee('Entoto Builders deleted.');
        // Once that confirmation has been shown, the name is gone from the list.
        $this->get('/orgs')->assertOk()->assertDontSee('Entoto Builders');
        $this->get($this->url())->assertNotFound();
        $this->actingAs($this->member)->get($this->url("/projects/{$this->project->id}"))->assertNotFound();

        // Nothing is erased yet.
        $this->assertModelExists($this->project);
    }

    public function test_every_new_organization_gets_a_unique_slug(): void
    {
        $this->actingAs($this->owner)->post('/orgs', ['name' => 'Abay Consulting']);
        $this->actingAs($this->owner)->post('/orgs', ['name' => 'Abay Consulting']);

        $slugs = Organization::where('name', 'Abay Consulting')->pluck('slug');

        $this->assertCount(2, $slugs->unique());
        $this->assertStringStartsWith('abay-consulting-', $slugs[0]);
    }
}
