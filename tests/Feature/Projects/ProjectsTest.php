<?php

namespace Tests\Feature\Projects;

use App\Enums\ProjectStatus;
use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The project list, the project form's new fields, and archiving. */
class ProjectsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $admin;

    private User $member;

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->owner = $this->addMember($this->organization, User::factory()->create(), Role::Owner);
        $this->admin = $this->addMember($this->organization, User::factory()->create(), Role::Admin);
        $this->member = $this->addMember($this->organization, User::factory()->create(), Role::Member);
        $this->viewer = $this->addMember($this->organization, User::factory()->create(), Role::Viewer);
    }

    private function url(string $path = ''): string
    {
        return "/orgs/{$this->organization->id}{$path}";
    }

    private function project(array $attributes = []): Project
    {
        return Project::factory()->for($this->organization)->create($attributes);
    }

    // ---- The list -------------------------------------------------------

    public function test_every_role_can_read_the_project_list(): void
    {
        $this->project(['name' => 'Bole Office', 'code' => 'BOLE', 'manager_id' => $this->admin->id]);

        foreach ([$this->owner, $this->admin, $this->member, $this->viewer] as $user) {
            $this->actingAs($user)->get($this->url('/projects'))
                ->assertOk()
                ->assertSee('Bole Office')
                ->assertSee('BOLE')
                ->assertSee($this->admin->name);
        }
    }

    public function test_only_managers_see_the_new_project_button(): void
    {
        $this->actingAs($this->admin)->get($this->url('/projects'))->assertSee('New project');
        $this->actingAs($this->member)->get($this->url('/projects'))->assertDontSee('New project');
        $this->actingAs($this->viewer)->get($this->url('/projects'))->assertDontSee('New project');
    }

    public function test_the_list_hides_archived_projects_unless_asked_for(): void
    {
        $this->project(['name' => 'Running Works', 'status' => 'active']);
        $this->project(['name' => 'Paused Works', 'status' => 'on_hold']);
        $this->project(['name' => 'Shelved Works', 'status' => 'archived']);

        $this->actingAs($this->member)->get($this->url('/projects'))
            ->assertOk()
            ->assertSee('Running Works')
            ->assertSee('Paused Works')
            ->assertDontSee('Shelved Works');

        $this->get($this->url('/projects?status=archived'))
            ->assertOk()
            ->assertSee('Shelved Works')
            ->assertDontSee('Running Works');

        $this->get($this->url('/projects?status=on_hold'))
            ->assertOk()
            ->assertSee('Paused Works')
            ->assertDontSee('Running Works')
            ->assertDontSee('Shelved Works');
    }

    public function test_unknown_filter_values_are_ignored(): void
    {
        $this->project(['name' => 'Running Works']);
        $this->project(['name' => 'Shelved Works', 'status' => 'archived']);

        $this->actingAs($this->member)->get($this->url('/projects?status=nonsense'))
            ->assertOk()
            ->assertSee('Running Works')
            ->assertDontSee('Shelved Works');

        $this->get($this->url('/projects?status[]=active&q[]=x'))->assertOk()->assertSee('Running Works');
    }

    public function test_the_list_can_be_searched_by_name_or_code(): void
    {
        $this->project(['name' => 'Bole Office', 'code' => 'BOLE']);
        $this->project(['name' => 'Airport Road', 'code' => 'ROAD7']);
        $this->project(['name' => '100% Done_Deal', 'code' => 'PCT']);

        $this->actingAs($this->member);

        $this->get($this->url('/projects?q=bole+off'))->assertSee('Bole Office')->assertDontSee('Airport Road');
        $this->get($this->url('/projects?q=road7'))->assertSee('Airport Road')->assertDontSee('Bole Office');

        // % and _ are searched for literally, not as wildcards.
        $this->get($this->url('/projects?q=%25'))->assertSee('100% Done_Deal')->assertDontSee('Bole Office');
        $this->get($this->url('/projects?q=_'))->assertSee('100% Done_Deal')->assertDontSee('Airport Road');

        $this->get($this->url('/projects?q=nothing-like-this'))->assertOk()->assertSee('No projects match this filter.');
    }

    public function test_the_list_is_paginated_and_keeps_its_filters(): void
    {
        foreach (range(1, 27) as $n) {
            $this->project(['name' => sprintf('Site %02d', $n), 'status' => 'on_hold']);
        }
        $this->project(['name' => 'Something Else', 'status' => 'on_hold']);

        $this->actingAs($this->member)->get($this->url('/projects?status=on_hold&q=site'))
            ->assertOk()
            ->assertSee('Site 25')
            ->assertDontSee('Site 26')
            ->assertSee('status=on_hold', false)
            ->assertSee('q=site', false);

        $this->get($this->url('/projects?status=on_hold&q=site&page=2'))
            ->assertOk()
            ->assertSee('Site 26')
            ->assertSee('Site 27')
            ->assertDontSee('Site 25')
            ->assertDontSee('Something Else');
    }

    public function test_the_list_shows_an_empty_state(): void
    {
        $this->actingAs($this->viewer)->get($this->url('/projects'))->assertOk()->assertSee('No projects yet.');
    }

    public function test_the_list_shows_only_this_organizations_projects(): void
    {
        $this->project(['name' => 'Ours']);
        Project::factory()->create(['name' => 'Theirs']);

        $this->actingAs($this->member)->get($this->url('/projects'))->assertSee('Ours')->assertDontSee('Theirs');
    }

    public function test_an_outsider_gets_404_on_the_list_and_on_archiving(): void
    {
        $project = $this->project();
        $outsider = User::factory()->create();
        $this->organizationWith($outsider);

        $this->actingAs($outsider);
        $this->get($this->url('/projects'))->assertNotFound();
        $this->post($this->url("/projects/{$project->id}/archive"))->assertNotFound();
        $this->post($this->url("/projects/{$project->id}/unarchive"))->assertNotFound();

        $this->assertSame(ProjectStatus::Active, $project->fresh()->status);
    }

    // ---- The form -------------------------------------------------------

    public function test_a_manager_can_create_a_project_with_every_field(): void
    {
        $this->actingAs($this->admin)->get($this->url('/projects/create'))->assertOk()->assertSee($this->member->name);

        $this->post($this->url('/projects'), [
            'name' => 'Bole Office',
            'budget' => '1000',
            'code' => 'bole1',
            'status' => 'planning',
            'start_date' => '2027-01-10',
            'end_date' => '2027-03-01',
            'manager_id' => $this->member->id,
            'client_name' => 'Ethio Build',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $project = Project::sole();
        $this->assertSame('BOLE1', $project->code);
        $this->assertSame(ProjectStatus::Planning, $project->status);
        $this->assertSame('2027-01-10', $project->start_date->toDateString());
        $this->assertSame('2027-03-01', $project->end_date->toDateString());
        $this->assertSame($this->member->id, $project->manager_id);
        $this->assertSame('Ethio Build', $project->client_name);
        $this->assertSame($this->organization->id, $project->organization_id);
    }

    public function test_a_code_is_generated_when_it_is_left_empty(): void
    {
        $this->actingAs($this->admin)
            ->post($this->url('/projects'), ['name' => 'Bole Office', 'budget' => '1000', 'code' => ''])
            ->assertSessionHasNoErrors();

        $project = Project::sole();
        $this->assertSame('BOL', $project->code);
        $this->assertSame(ProjectStatus::Active, $project->status);
    }

    public function test_a_bad_code_is_rejected_with_a_friendly_message(): void
    {
        $this->actingAs($this->admin);

        foreach (['A', 'TOOLONGCODE1', 'BO-LE', 'BO LE', 'ቦሌ'] as $code) {
            $this->post($this->url('/projects'), ['name' => 'Bole Office', 'budget' => '1000', 'code' => $code])
                ->assertSessionHasErrors(['code' => 'The code must be 2 to 10 letters or digits, for example BOLE.']);
        }

        $this->assertSame(0, Project::count());
    }

    public function test_a_code_must_be_unique_within_the_organization_but_not_across_organizations(): void
    {
        $this->project(['code' => 'BOLE']);
        $elsewhere = Project::factory()->create(['code' => 'ROAD']);

        $this->actingAs($this->admin);

        // Taken here, whatever the letter case.
        $this->post($this->url('/projects'), ['name' => 'Second', 'budget' => '1', 'code' => 'bole'])
            ->assertSessionHasErrors(['code' => 'Another project in this organization already uses this code.']);

        // Used by another organization: allowed.
        $this->post($this->url('/projects'), ['name' => 'Third', 'budget' => '1', 'code' => 'ROAD'])
            ->assertSessionHasNoErrors();

        $this->assertSame('ROAD', $this->organization->projects()->where('name', 'Third')->sole()->code);
        $this->assertSame('ROAD', $elsewhere->fresh()->code);
    }

    public function test_a_project_can_keep_its_own_code_and_change_it(): void
    {
        $project = $this->project(['code' => 'BOLE']);
        $this->project(['code' => 'ROAD']);

        $this->actingAs($this->admin);

        $this->put($this->url("/projects/{$project->id}"), ['name' => 'Bole', 'budget' => '1', 'code' => 'BOLE'])->assertSessionHasNoErrors();
        $this->put($this->url("/projects/{$project->id}"), ['name' => 'Bole', 'budget' => '1', 'code' => 'road'])->assertSessionHasErrors('code');
        $this->put($this->url("/projects/{$project->id}"), ['name' => 'Bole', 'budget' => '1', 'code' => 'new2'])->assertSessionHasNoErrors();

        $this->assertSame('NEW2', $project->fresh()->code);
    }

    public function test_the_end_date_cannot_be_before_the_start_date(): void
    {
        $this->actingAs($this->admin);

        $this->post($this->url('/projects'), ['name' => 'Bole', 'budget' => '1', 'start_date' => '2027-03-01', 'end_date' => '2027-02-28'])
            ->assertSessionHasErrors(['end_date' => 'The end date cannot be before the start date.']);
        $this->assertSame(0, Project::count());

        // The same day is fine.
        $this->post($this->url('/projects'), ['name' => 'Bole', 'budget' => '1', 'start_date' => '2027-03-01', 'end_date' => '2027-03-01'])
            ->assertSessionHasNoErrors();

        // On an update that sends only one date, it is checked against the stored other.
        $project = Project::sole();
        $this->put($this->url("/projects/{$project->id}"), ['name' => 'Bole', 'budget' => '1', 'end_date' => '2027-01-01'])
            ->assertSessionHasErrors('end_date');
        $this->put($this->url("/projects/{$project->id}"), ['name' => 'Bole', 'budget' => '1', 'start_date' => 'not a date'])
            ->assertSessionHasErrors('start_date');

        $this->assertSame('2027-03-01', $project->fresh()->end_date->toDateString());
    }

    public function test_the_manager_must_be_a_member_of_this_organization(): void
    {
        $stranger = User::factory()->create();
        $this->organizationWith($stranger);

        $this->actingAs($this->admin)
            ->post($this->url('/projects'), ['name' => 'Bole', 'budget' => '1', 'manager_id' => $stranger->id])
            ->assertSessionHasErrors(['manager_id' => 'Choose a manager who is a member of this organization.']);

        $this->assertSame(0, Project::count());

        $this->post($this->url('/projects'), ['name' => 'Bole', 'budget' => '1', 'manager_id' => $this->viewer->id])
            ->assertSessionHasNoErrors();

        $this->assertSame($this->viewer->id, Project::sole()->manager_id);
    }

    public function test_an_unknown_status_is_rejected(): void
    {
        $this->actingAs($this->admin)
            ->post($this->url('/projects'), ['name' => 'Bole', 'budget' => '1', 'status' => 'nonsense'])
            ->assertSessionHasErrors('status');
    }

    public function test_an_update_that_omits_the_new_fields_keeps_them_and_an_empty_field_clears_it(): void
    {
        $project = $this->project([
            'code' => 'BOLE',
            'status' => 'on_hold',
            'start_date' => '2027-01-10',
            'end_date' => '2027-03-01',
            'manager_id' => $this->member->id,
            'client_name' => 'Ethio Build',
        ]);

        // Only name and budget: nothing else changes.
        $this->actingAs($this->admin)
            ->put($this->url("/projects/{$project->id}"), ['name' => 'Renamed', 'budget' => '500'])
            ->assertSessionHasNoErrors();

        $project->refresh();
        $this->assertSame('Renamed', $project->name);
        $this->assertSame(500_00, $project->budget_santim);
        $this->assertSame('BOLE', $project->code);
        $this->assertSame(ProjectStatus::OnHold, $project->status);
        $this->assertSame('2027-01-10', $project->start_date->toDateString());
        $this->assertSame('2027-03-01', $project->end_date->toDateString());
        $this->assertSame($this->member->id, $project->manager_id);
        $this->assertSame('Ethio Build', $project->client_name);

        // Sent empty: cleared, except the code and the status, which cannot be empty.
        $this->put($this->url("/projects/{$project->id}"), [
            'name' => 'Renamed', 'budget' => '500',
            'code' => '', 'status' => '', 'start_date' => '', 'end_date' => '', 'manager_id' => '', 'client_name' => '',
        ])->assertSessionHasNoErrors();

        $project->refresh();
        $this->assertSame('BOLE', $project->code);
        $this->assertSame(ProjectStatus::OnHold, $project->status);
        $this->assertNull($project->start_date);
        $this->assertNull($project->end_date);
        $this->assertNull($project->manager_id);
        $this->assertNull($project->client_name);
    }

    public function test_the_tenant_of_a_new_project_cannot_be_chosen_through_the_form(): void
    {
        $other = Organization::factory()->create();

        $this->actingAs($this->admin)
            ->post($this->url('/projects'), ['name' => 'Bole', 'budget' => '1', 'organization_id' => $other->id, 'archived_at' => '2020-01-01'])
            ->assertSessionHasNoErrors();

        $project = Project::sole();
        $this->assertSame($this->organization->id, $project->organization_id);
        $this->assertNull($project->archived_at);
    }

    public function test_members_and_viewers_cannot_create_edit_or_archive_projects(): void
    {
        $project = $this->project(['name' => 'Bole Office']);

        foreach ([$this->member, $this->viewer] as $user) {
            $this->actingAs($user);

            $this->get($this->url('/projects/create'))->assertForbidden();
            $this->post($this->url('/projects'), ['name' => 'Sneaky', 'budget' => '1'])->assertForbidden();
            $this->get($this->url("/projects/{$project->id}/edit"))->assertForbidden();
            $this->put($this->url("/projects/{$project->id}"), ['name' => 'Sneaky', 'budget' => '1'])->assertForbidden();
            $this->post($this->url("/projects/{$project->id}/archive"))->assertForbidden();
            $this->post($this->url("/projects/{$project->id}/unarchive"))->assertForbidden();

            // Reading still works, without the manager's buttons.
            $this->get($this->url("/projects/{$project->id}"))
                ->assertOk()
                ->assertSee('Bole Office')
                ->assertDontSee('Edit project')
                ->assertDontSee('Archive')
                ->assertDontSee('Add milestone');
        }

        $this->assertSame(1, Project::count());
        $this->assertSame('Bole Office', $project->fresh()->name);
        $this->assertSame(ProjectStatus::Active, $project->fresh()->status);
    }

    // ---- The page header and archiving ------------------------------------

    public function test_the_project_page_shows_the_code_status_and_overview(): void
    {
        $project = $this->project([
            'name' => 'Bole Office', 'code' => 'BOLE', 'status' => 'on_hold',
            'start_date' => '2027-01-10', 'end_date' => '2027-03-01',
            'manager_id' => $this->member->id, 'client_name' => 'Ethio Build',
        ]);

        $this->actingAs($this->viewer)->get($this->url("/projects/{$project->id}"))
            ->assertOk()
            ->assertSee('BOLE')
            ->assertSee('On hold')
            ->assertSee('10 Jan 2027')
            ->assertSee('1 Mar 2027')
            ->assertSee($this->member->name)
            ->assertSee('Ethio Build')
            ->assertSee('No milestones yet.');

        $this->actingAs($this->owner)->get($this->url("/projects/{$project->id}"))
            ->assertOk()
            ->assertSee('Add milestone');

        // Editing, archiving and deleting are on the project's Settings tab, for managers only.
        $this->get($this->url("/projects/{$project->id}/settings"))->assertOk()
            ->assertSee('Project details')->assertSee('Archive')->assertSee('Delete this project and all its tasks?');
        $this->actingAs($this->viewer)->get($this->url("/projects/{$project->id}/settings"))->assertOk()
            ->assertSee('Task fields')->assertDontSee('Project details')->assertDontSee('Delete this project and all its tasks?');
    }

    public function test_a_manager_can_archive_and_unarchive_a_project(): void
    {
        $project = $this->project(['name' => 'Bole Office']);

        $this->actingAs($this->admin)
            ->post($this->url("/projects/{$project->id}/archive"))
            ->assertRedirect($this->url("/projects/{$project->id}"))
            ->assertSessionHas('status', 'Project archived.');

        $project->refresh();
        $this->assertSame(ProjectStatus::Archived, $project->status);
        $this->assertNotNull($project->archived_at);
        $this->assertTrue($project->isArchived());

        // Still readable by everyone, and offered for restoring to managers.
        $this->actingAs($this->viewer)->get($this->url("/projects/{$project->id}"))->assertOk()->assertSee('This project is archived.');
        $this->actingAs($this->owner)->get($this->url("/projects/{$project->id}"))->assertOk()->assertSee('Unarchive');

        $this->post($this->url("/projects/{$project->id}/unarchive"))
            ->assertRedirect($this->url("/projects/{$project->id}"))
            ->assertSessionHas('status', 'Project restored.');

        $project->refresh();
        $this->assertSame(ProjectStatus::Active, $project->status);
        $this->assertNull($project->archived_at);

        $events = AuditEvent::where('organization_id', $this->organization->id)->where('action', 'project.updated')->orderBy('id')->get();
        $this->assertCount(2, $events);
        $this->assertSame(['active', 'archived'], $events[0]->changes['status']);
        $this->assertSame(['archived', 'active'], $events[1]->changes['status']);
        $this->assertSame($this->admin->id, $events[0]->actor_id);
        $this->assertSame($this->owner->id, $events[1]->actor_id);
        $this->assertSame($project->id, $events[0]->project_id);
    }

    public function test_unarchiving_a_project_that_is_not_archived_leaves_its_status_alone(): void
    {
        $project = $this->project(['status' => 'on_hold']);

        $this->actingAs($this->admin)->post($this->url("/projects/{$project->id}/unarchive"))->assertRedirect();

        $this->assertSame(ProjectStatus::OnHold, $project->fresh()->status);
    }

    public function test_the_archive_date_follows_a_status_chosen_in_the_form(): void
    {
        $project = $this->project();

        $this->actingAs($this->admin)
            ->put($this->url("/projects/{$project->id}"), ['name' => 'Bole', 'budget' => '1', 'status' => 'archived'])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($project->fresh()->archived_at);

        $this->put($this->url("/projects/{$project->id}"), ['name' => 'Bole', 'budget' => '1', 'status' => 'completed'])
            ->assertSessionHasNoErrors();
        $this->assertNull($project->fresh()->archived_at);
        $this->assertSame(ProjectStatus::Completed, $project->fresh()->status);
    }

    public function test_another_organizations_project_cannot_be_archived_through_my_organization(): void
    {
        $theirs = Project::factory()->create();

        $this->actingAs($this->owner)->post($this->url("/projects/{$theirs->id}/archive"))->assertNotFound();

        $this->assertSame(ProjectStatus::Active, $theirs->fresh()->status);
    }
}
