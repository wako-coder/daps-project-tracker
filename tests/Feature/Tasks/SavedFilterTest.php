<?php

namespace Tests\Feature\Tasks;

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Label;
use App\Models\Milestone;
use App\Models\Organization;
use App\Models\Project;
use App\Models\SavedFilter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SavedFilterTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $admin;

    private User $member;

    private User $viewer;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create(['name' => 'Entoto Builders']);
        $this->owner = $this->addMember($this->organization, User::factory()->create(), Role::Owner);
        $this->admin = $this->addMember($this->organization, User::factory()->create(), Role::Admin);
        $this->member = $this->addMember($this->organization, User::factory()->create(), Role::Member);
        $this->viewer = $this->addMember($this->organization, User::factory()->create(), Role::Viewer);
        $this->project = Project::factory()->for($this->organization)->create(['name' => 'Bole Road']);

        // The task list that includes the partial belongs to another module,
        // so the partial is rendered here on a page of its own, through the
        // same middleware as every organization page.
        Route::middleware(['web', 'auth', 'verified', 'member'])->scopeBindings()
            ->get('/orgs/{organization}/projects/{project}/saved-filters-preview', fn (Organization $organization, Project $project) => view('search.partials.saved-filters', ['organization' => $organization, 'project' => $project]));
    }

    private function storeUrl(?Project $project = null): string
    {
        return route('saved-filters.store', [$this->organization, $project ?? $this->project]);
    }

    private function filter(User $user, string $name, array $query = ['status' => 'todo'], bool $shared = false, ?Project $project = null): SavedFilter
    {
        $project ??= $this->project;

        return $project->organization->savedFilters()->forceCreate([
            'user_id' => $user->id,
            'name' => $name,
            'query' => ['project_id' => $project->id] + $query,
            'is_shared' => $shared,
        ]);
    }

    private function partial(User $as, array $query = [], ?Project $project = null): TestResponse
    {
        $project ??= $this->project;

        return $this->actingAs($as)->get("/orgs/{$project->organization_id}/projects/{$project->id}/saved-filters-preview?".http_build_query($query));
    }

    public function test_a_member_saves_a_filter_and_only_the_contract_keys_are_kept(): void
    {
        $label = Label::factory()->for($this->organization)->create();
        $milestone = Milestone::factory()->for($this->project)->create();
        $elsewhere = Project::factory()->for($this->organization)->create();

        $this->actingAs($this->member)->post($this->storeUrl(), [
            'name' => 'My open work',
            'status' => 'in_progress',
            'priority' => 'high',
            'assignee' => 'me',
            'label' => (string) $label->id,
            'milestone' => (string) $milestone->id,
            'due' => 'week',
            'sort' => 'due',
            // None of these may be stored or obeyed.
            'project_id' => $elsewhere->id,
            'organization_id' => 999,
            'user_id' => $this->admin->id,
            'scope' => 'projects',
            'page' => 3,
            'q' => 'x',
            'query' => ['status' => 'done'],
        ])->assertRedirect(route('projects.show', [$this->organization, $this->project, 'status' => 'in_progress', 'priority' => 'high', 'assignee' => 'me', 'label' => $label->id, 'milestone' => $milestone->id, 'due' => 'week', 'sort' => 'due']))
            ->assertSessionHas('status');

        $filter = SavedFilter::sole();
        $this->assertSame('My open work', $filter->name);
        $this->assertSame('tasks', $filter->scope);
        $this->assertSame($this->member->id, $filter->user_id);
        $this->assertSame($this->organization->id, $filter->organization_id);
        $this->assertFalse($filter->is_shared);
        $this->assertEquals([
            'project_id' => $this->project->id,
            'status' => 'in_progress',
            'priority' => 'high',
            'assignee' => 'me',
            'label' => $label->id,
            'milestone' => $milestone->id,
            'due' => 'week',
            'sort' => 'due',
        ], $filter->query);
        $this->assertSame(0, AuditEvent::where('action', 'like', 'saved_filter.%')->count());
    }

    public function test_the_assignee_can_be_a_member_me_or_none(): void
    {
        foreach ([[(string) $this->admin->id, $this->admin->id], ['me', 'me'], ['none', 'none']] as [$input, $stored]) {
            $this->actingAs($this->member)->post($this->storeUrl(), ['name' => "Assignee {$input}", 'assignee' => $input])->assertSessionHasNoErrors();
            $this->assertSame($stored, SavedFilter::where('name', "Assignee {$input}")->sole()->query['assignee']);
        }
    }

    public function test_bad_values_are_rejected(): void
    {
        $bad = [
            ['status' => 'archived'],
            ['status' => ['todo']],
            ['priority' => 'urgent'],
            ['assignee' => 'everyone'],
            ['assignee' => '1 or 1=1'],
            ['assignee' => '-1'],
            ['label' => 'abc'],
            ['label' => '1.5'],
            ['milestone' => 'x'],
            ['milestone' => '0'],
            ['due' => 'tomorrow'],
            ['sort' => 'title; drop table tasks'],
        ];

        foreach ($bad as $input) {
            $this->actingAs($this->member)->post($this->storeUrl(), ['name' => 'Bad'] + $input)
                ->assertSessionHasErrorsIn('savedFilter', array_keys($input));
        }

        // One bad value spoils the whole request, even beside a good one.
        $this->actingAs($this->member)->post($this->storeUrl(), ['name' => 'Bad', 'status' => 'todo', 'due' => 'never'])
            ->assertSessionHasErrorsIn('savedFilter', ['due']);

        $this->assertSame(0, SavedFilter::count());
    }

    public function test_a_name_and_at_least_one_filter_are_required(): void
    {
        $this->actingAs($this->member);

        $this->post($this->storeUrl(), ['status' => 'todo'])->assertSessionHasErrorsIn('savedFilter', ['name']);
        $this->post($this->storeUrl(), ['name' => str_repeat('n', 81), 'status' => 'todo'])->assertSessionHasErrorsIn('savedFilter', ['name']);
        $this->post($this->storeUrl(), ['name' => 'Nothing'])->assertSessionHasErrorsIn('savedFilter', ['filter']);
        $this->post($this->storeUrl(), ['name' => 'Nothing', 'status' => '', 'page' => 2, 'project_id' => 5])->assertSessionHasErrorsIn('savedFilter', ['filter']);

        $this->assertSame(0, SavedFilter::count());

        $this->post($this->storeUrl(), ['name' => str_repeat('n', 80), 'sort' => 'priority'])->assertSessionHasNoErrors();
        $this->assertSame(1, SavedFilter::count());
    }

    public function test_ids_from_another_organization_or_project_are_rejected(): void
    {
        $other = Organization::factory()->create();
        $stranger = $this->addMember($other, User::factory()->create());
        $foreignLabel = Label::factory()->for($other)->create();
        $foreignMilestone = Milestone::factory()->for(Project::factory()->for($other))->create();
        $siblingMilestone = Milestone::factory()->for(Project::factory()->for($this->organization))->create();

        $this->actingAs($this->member);

        $this->post($this->storeUrl(), ['name' => 'X', 'label' => $foreignLabel->id])->assertSessionHasErrorsIn('savedFilter', ['label']);
        $this->post($this->storeUrl(), ['name' => 'X', 'milestone' => $foreignMilestone->id])->assertSessionHasErrorsIn('savedFilter', ['milestone']);
        $this->post($this->storeUrl(), ['name' => 'X', 'milestone' => $siblingMilestone->id])->assertSessionHasErrorsIn('savedFilter', ['milestone']);
        $this->post($this->storeUrl(), ['name' => 'X', 'assignee' => $stranger->id])->assertSessionHasErrorsIn('savedFilter', ['assignee']);

        $this->assertSame(0, SavedFilter::count());
    }

    public function test_only_managers_can_share_a_filter(): void
    {
        $this->actingAs($this->member)->post($this->storeUrl(), ['name' => 'Member tries', 'status' => 'todo', 'is_shared' => '1'])->assertSessionHasNoErrors();
        $this->assertFalse(SavedFilter::where('name', 'Member tries')->sole()->is_shared);
        $this->assertSame(0, AuditEvent::where('action', 'saved_filter.shared')->count());

        foreach ([$this->admin, $this->owner] as $manager) {
            $this->actingAs($manager)->post($this->storeUrl(), ['name' => "Team {$manager->id}", 'status' => 'todo', 'is_shared' => '1'])->assertSessionHasNoErrors();
            $shared = SavedFilter::where('name', "Team {$manager->id}")->sole();
            $this->assertTrue($shared->is_shared);
            $this->assertSame($manager->id, $shared->user_id);

            $event = AuditEvent::where('action', 'saved_filter.shared')->where('subject_id', $shared->id)->sole();
            $this->assertSame($manager->id, $event->actor_id);
            $this->assertSame($this->organization->id, $event->organization_id);
            $this->assertSame($this->project->id, $event->project_id);
            $this->assertSame("Team {$manager->id}", $event->subject_label);
        }

        // A manager's filter stays private unless they ask.
        $this->actingAs($this->admin)->post($this->storeUrl(), ['name' => 'Admin private', 'status' => 'done'])->assertSessionHasNoErrors();
        $this->assertFalse(SavedFilter::where('name', 'Admin private')->sole()->is_shared);
    }

    public function test_a_viewer_cannot_save_or_delete_filters(): void
    {
        $shared = $this->filter($this->admin, 'Team view', shared: true);
        $own = $this->filter($this->viewer, 'From before I was a viewer');

        $this->actingAs($this->viewer);

        $this->post($this->storeUrl(), ['name' => 'Viewer', 'status' => 'todo'])->assertForbidden();
        $this->delete(route('saved-filters.destroy', [$this->organization, $shared]))->assertForbidden();
        $this->delete(route('saved-filters.destroy', [$this->organization, $own]))->assertForbidden();

        $this->assertSame(2, SavedFilter::count());
    }

    public function test_the_list_shows_my_filters_and_shared_ones_but_never_someone_elses_private_filter(): void
    {
        $elsewhere = Project::factory()->for($this->organization)->create();
        $mine = $this->filter($this->member, 'Mine open', ['status' => 'todo']);
        $shared = $this->filter($this->admin, 'Team overdue', ['due' => 'overdue'], shared: true);
        $this->filter($this->admin, 'Admin private secret');
        $this->filter($this->member, 'Mine on another project', project: $elsewhere);

        $this->partial($this->member)->assertOk()
            ->assertSee('Mine open')
            ->assertSee('Team overdue')
            ->assertSee('Shared')
            ->assertDontSee('Admin private secret')
            ->assertDontSee('Mine on another project')
            // A member deletes their own, not the shared one of someone else.
            ->assertSee(route('saved-filters.destroy', [$this->organization, $mine]), false)
            ->assertDontSee(route('saved-filters.destroy', [$this->organization, $shared]), false);

        // Managers see no more private filters than anyone else, but may delete shared ones.
        $this->partial($this->owner)->assertOk()
            ->assertSee('Team overdue')
            ->assertDontSee('Mine open')
            ->assertDontSee('Admin private secret')
            ->assertSee(route('saved-filters.destroy', [$this->organization, $shared]), false);

        // A viewer sees shared filters, with nothing to change.
        $this->partial($this->viewer, ['status' => 'todo'])->assertOk()
            ->assertSee('Team overdue')
            ->assertDontSee('Mine open')
            ->assertDontSee('<form', false);
    }

    public function test_a_saved_link_reproduces_the_query_string(): void
    {
        $label = Label::factory()->for($this->organization)->create();

        $this->actingAs($this->member)->post($this->storeUrl(), ['name' => 'Urgent mine', 'priority' => 'high', 'assignee' => 'me', 'label' => $label->id, 'sort' => 'due'])->assertSessionHasNoErrors();

        $expected = route('projects.show', [$this->organization, $this->project]).'?'.http_build_query(['priority' => 'high', 'assignee' => 'me', 'label' => $label->id, 'sort' => 'due']);

        $this->partial($this->member)->assertOk()->assertSee('href="'.e($expected).'"', false)->assertDontSee('project_id');
        $this->actingAs($this->member)->get($expected)->assertOk();
    }

    public function test_the_save_form_carries_the_current_filter_and_only_that(): void
    {
        $this->partial($this->member, ['status' => 'done', 'assignee' => 'none', 'priority' => 'bogus', 'page' => 2, 'project_id' => 9])->assertOk()
            ->assertSee('action="'.route('saved-filters.store', [$this->organization, $this->project]).'"', false)
            ->assertSee('<input type="hidden" name="status" value="done">', false)
            ->assertSee('<input type="hidden" name="assignee" value="none">', false)
            ->assertDontSee('name="priority"', false)
            ->assertDontSee('name="page"', false)
            ->assertDontSee('name="project_id"', false)
            ->assertSee('Save current filter as')
            ->assertDontSee('Share with everyone');

        $this->partial($this->admin, ['status' => 'done'])->assertOk()->assertSee('Share with everyone');
    }

    public function test_it_renders_nothing_when_there_is_nothing_to_list_or_save(): void
    {
        $this->filter($this->admin, 'Admin private secret');

        $this->assertSame('', trim($this->partial($this->member)->assertOk()->getContent()));
        $this->assertSame('', trim($this->partial($this->member, ['page' => 2, 'status' => 'bogus'])->assertOk()->getContent()));
        $this->assertSame('', trim($this->partial($this->viewer, ['status' => 'todo'])->assertOk()->getContent()));
        $this->assertNotSame('', trim($this->partial($this->member, ['status' => 'todo'])->assertOk()->getContent()));
    }

    public function test_the_owner_of_a_filter_can_delete_it(): void
    {
        $filter = $this->filter($this->member, 'Mine');

        $this->actingAs($this->member)->delete(route('saved-filters.destroy', [$this->organization, $filter]))
            ->assertRedirect(route('projects.show', [$this->organization, $this->project]))
            ->assertSessionHas('status');

        $this->assertModelMissing($filter);
        $this->assertSame(0, AuditEvent::where('action', 'saved_filter.deleted')->count());
    }

    public function test_a_private_filter_can_be_deleted_by_nobody_else(): void
    {
        $filter = $this->filter($this->member, 'Mine');

        foreach ([$this->owner, $this->admin, $this->addMember($this->organization, User::factory()->create())] as $someoneElse) {
            $this->actingAs($someoneElse)->delete(route('saved-filters.destroy', [$this->organization, $filter]))->assertNotFound();
        }

        $this->assertModelExists($filter);
    }

    public function test_a_shared_filter_is_deleted_by_its_owner_or_a_manager_only(): void
    {
        $first = $this->filter($this->admin, 'Team one', shared: true);
        $second = $this->filter($this->admin, 'Team two', shared: true);

        $this->actingAs($this->member)->delete(route('saved-filters.destroy', [$this->organization, $first]))->assertForbidden();
        $this->assertModelExists($first);

        $this->actingAs($this->owner)->delete(route('saved-filters.destroy', [$this->organization, $first]))->assertRedirect();
        $this->actingAs($this->admin)->delete(route('saved-filters.destroy', [$this->organization, $second]))->assertRedirect();

        $this->assertModelMissing($first);
        $this->assertModelMissing($second);

        $event = AuditEvent::where('action', 'saved_filter.deleted')->where('subject_id', $first->id)->sole();
        $this->assertSame($this->owner->id, $event->actor_id);
        $this->assertSame('Team one', $event->subject_label);
        $this->assertSame($this->project->id, $event->project_id);
        $this->assertSame(2, AuditEvent::where('action', 'saved_filter.deleted')->count());
    }

    public function test_another_organizations_filter_is_a_404(): void
    {
        $other = Organization::factory()->create();
        $otherProject = Project::factory()->for($other)->create();
        $foreign = $this->filter($this->addMember($other, User::factory()->create()), 'Foreign secret', shared: true, project: $otherProject);

        // Even for an owner here who is an admin there too, under this organization's URL.
        $this->addMember($other, $this->owner, Role::Admin);

        $this->actingAs($this->owner)->delete(route('saved-filters.destroy', [$this->organization, $foreign]))->assertNotFound();
        $this->actingAs($this->member)->delete(route('saved-filters.destroy', [$other, $foreign]))->assertNotFound();
        $this->assertModelExists($foreign);

        // Nor can a filter be saved against another organization's project.
        $this->actingAs($this->owner)->post($this->storeUrl($otherProject), ['name' => 'Planted', 'status' => 'todo'])->assertNotFound();
        $this->actingAs($this->member)->post(route('saved-filters.store', [$other, $otherProject]), ['name' => 'Planted', 'status' => 'todo'])->assertNotFound();
        $this->assertSame(0, SavedFilter::where('name', 'Planted')->count());

        $this->partial($this->member)->assertOk()->assertDontSee('Foreign secret');
    }

    public function test_an_outsider_cannot_reach_saved_filters(): void
    {
        $outsider = User::factory()->create();
        $this->organizationWith($outsider);
        $filter = $this->filter($this->admin, 'Team', shared: true);

        $this->actingAs($outsider)->post($this->storeUrl(), ['name' => 'X', 'status' => 'todo'])->assertNotFound();
        $this->actingAs($outsider)->delete(route('saved-filters.destroy', [$this->organization, $filter]))->assertNotFound();

        $this->assertSame(1, SavedFilter::count());
    }
}
