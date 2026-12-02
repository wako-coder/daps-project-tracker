<?php

namespace Tests\Feature\Tasks;

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Label;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LabelsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $admin;

    private User $member;

    private User $viewer;

    private Organization $other;

    private User $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->owner = $this->addMember($this->organization, User::factory()->create(), Role::Owner);
        $this->admin = $this->addMember($this->organization, User::factory()->create(), Role::Admin);
        $this->member = $this->addMember($this->organization, User::factory()->create(), Role::Member);
        $this->viewer = $this->addMember($this->organization, User::factory()->create(), Role::Viewer);

        $this->outsider = User::factory()->create();
        $this->other = $this->organizationWith($this->outsider);
    }

    private function url(string $path = ''): string
    {
        return "/orgs/{$this->organization->id}/settings/labels{$path}";
    }

    public function test_an_admin_can_add_change_and_delete_labels(): void
    {
        $this->actingAs($this->admin);

        $this->get($this->url())->assertOk()->assertSee('No labels yet. Add the first one below.');

        $this->post($this->url(), ['name' => 'urgent', 'color' => '#FF0000'])->assertSessionHasNoErrors()->assertRedirect($this->url());

        $label = $this->organization->labels()->sole();
        $this->assertSame(['urgent', '#ff0000'], [$label->name, $label->color]);

        $this->get($this->url())->assertOk()->assertSee('urgent')->assertSee('#ff0000')->assertSee('Not used');

        $this->put($this->url("/{$label->id}"), ['name' => 'blocked', 'color' => '#00ff00'])->assertSessionHasNoErrors()->assertRedirect($this->url());
        $this->assertSame(['blocked', '#00ff00'], [$label->fresh()->name, $label->fresh()->color]);

        $this->delete($this->url("/{$label->id}"))->assertRedirect($this->url());
        $this->assertModelMissing($label);

        $this->assertSame(
            ['label.created', 'label.updated', 'label.deleted'],
            AuditEvent::where('subject_type', 'label')->orderBy('id')->pluck('action')->all(),
        );
        $this->assertSame($this->admin->id, AuditEvent::where('action', 'label.created')->value('actor_id'));
    }

    public function test_the_owner_can_manage_labels_too(): void
    {
        $this->actingAs($this->owner)->post($this->url(), ['name' => 'urgent', 'color' => '#ff0000'])->assertSessionHasNoErrors();

        $this->assertSame(1, $this->organization->labels()->count());
    }

    public function test_label_validation(): void
    {
        $this->actingAs($this->admin);

        $this->post($this->url(), ['name' => '', 'color' => '#ff0000'])->assertSessionHasErrors('name');
        $this->post($this->url(), ['name' => str_repeat('x', 51), 'color' => '#ff0000'])->assertSessionHasErrors('name');
        $this->post($this->url(), ['name' => 'ok'])->assertSessionHasErrors('color');

        foreach (['red', '#fff', '#gggggg', 'ff0000', '#ff00001', '#ff0000;background:url(x)', '#ff0000 #ff0000'] as $color) {
            $this->post($this->url(), ['name' => 'ok', 'color' => $color])->assertSessionHasErrors('color');
        }

        $this->assertSame(0, $this->organization->labels()->count());
    }

    public function test_a_label_name_is_unique_within_the_organization_only(): void
    {
        $urgent = Label::factory()->for($this->organization)->create(['name' => 'urgent']);
        $blocked = Label::factory()->for($this->organization)->create(['name' => 'blocked']);
        Label::factory()->for($this->other)->create(['name' => 'theirs']);

        $this->actingAs($this->admin);

        $this->post($this->url(), ['name' => 'urgent', 'color' => '#ff0000'])->assertSessionHasErrors('name');

        // Renaming onto another label's name: the error belongs to that row's form.
        $this->put($this->url("/{$blocked->id}"), ['name' => 'urgent', 'color' => '#ff0000'])
            ->assertSessionHasErrorsIn("label{$blocked->id}", 'name');
        $this->assertSame('blocked', $blocked->fresh()->name);
        $this->followingRedirects()->from($this->url())->put($this->url("/{$blocked->id}"), ['name' => 'urgent', 'color' => '#ff0000'])
            ->assertOk()->assertSee('This organization already has a label with that name.');

        // Keeping its own name, and taking a name another organization uses, are both fine.
        $this->put($this->url("/{$urgent->id}"), ['name' => 'urgent', 'color' => '#123456'])->assertSessionHasNoErrors();
        $this->post($this->url(), ['name' => 'theirs', 'color' => '#ff0000'])->assertSessionHasNoErrors();

        $this->assertSame(3, $this->organization->labels()->count());
    }

    public function test_deleting_a_label_removes_it_from_tasks_but_keeps_the_tasks(): void
    {
        $label = Label::factory()->for($this->organization)->create(['name' => 'urgent']);
        $task = Task::factory()->for(Project::factory()->for($this->organization))->create();
        $task->labels()->attach($label);

        $this->actingAs($this->admin);

        $this->get($this->url())->assertOk()->assertSee('On 1 task');

        $this->delete($this->url("/{$label->id}"))->assertRedirect();

        $this->assertSame(0, DB::table('label_task')->count());
        $this->assertModelExists($task);
        $this->get("/orgs/{$this->organization->id}/projects/{$task->project_id}/tasks/{$task->id}")->assertOk()->assertDontSee('urgent');
    }

    public function test_members_and_viewers_cannot_manage_labels(): void
    {
        $label = Label::factory()->for($this->organization)->create(['name' => 'urgent', 'color' => '#ff0000']);

        foreach ([$this->member, $this->viewer] as $user) {
            $this->actingAs($user);

            $this->get($this->url())->assertForbidden();
            $this->post($this->url(), ['name' => 'new', 'color' => '#ff0000'])->assertForbidden();
            $this->put($this->url("/{$label->id}"), ['name' => 'changed', 'color' => '#00ff00'])->assertForbidden();
            $this->delete($this->url("/{$label->id}"))->assertForbidden();
        }

        $this->assertSame(['urgent'], $this->organization->labels()->pluck('name')->all());
    }

    public function test_another_organizations_label_is_out_of_reach(): void
    {
        $ours = Label::factory()->for($this->organization)->create(['name' => 'urgent', 'color' => '#ff0000']);
        $theirs = Label::factory()->for($this->other)->create(['name' => 'theirs']);

        // An outsider on our URLs.
        $this->actingAs($this->outsider);
        $this->get($this->url())->assertNotFound()->assertDontSee('urgent');
        $this->post($this->url(), ['name' => 'planted', 'color' => '#ff0000'])->assertNotFound();
        $this->put($this->url("/{$ours->id}"), ['name' => 'hijacked', 'color' => '#00ff00'])->assertNotFound();
        $this->delete($this->url("/{$ours->id}"))->assertNotFound();

        // Our admin, their label id under our organization.
        $this->actingAs($this->admin);
        $this->put($this->url("/{$theirs->id}"), ['name' => 'hijacked', 'color' => '#00ff00'])->assertNotFound();
        $this->delete($this->url("/{$theirs->id}"))->assertNotFound();
        $this->get($this->url())->assertOk()->assertDontSee('theirs');

        $this->assertSame('urgent', $ours->fresh()->name);
        $this->assertSame('theirs', $theirs->fresh()->name);
        $this->assertSame(1, $this->organization->labels()->count());
    }

    public function test_a_tasks_labels_show_as_coloured_badges(): void
    {
        $label = Label::factory()->for($this->organization)->create(['name' => 'urgent', 'color' => '#ab12cd']);
        $task = Task::factory()->for(Project::factory()->for($this->organization))->create();
        $task->labels()->attach($label);

        $this->actingAs($this->viewer)
            ->get("/orgs/{$this->organization->id}/projects/{$task->project_id}")
            ->assertOk()
            ->assertSee('urgent')
            ->assertSee('border-color: #ab12cd', false);
    }
}
