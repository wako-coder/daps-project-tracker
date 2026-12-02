<?php

namespace Tests\Feature\Projects;

use App\Enums\Role;
use App\Models\Automation;
use App\Models\BudgetCategory;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Label;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectTemplate;
use App\Models\Task;
use App\Models\User;
use App\Support\Budget\Budget;
use App\Support\Tasks\Dependencies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Saving a project as a template and making new projects from templates. */
class ProjectTemplatesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->owner = $this->addMember($this->organization, User::factory()->create(), Role::Owner);
        $this->actingAs($this->owner);
    }

    private function create(array $input): Project
    {
        $this->post("/orgs/{$this->organization->id}/projects", $input + ['budget' => '0'])->assertSessionHasNoErrors();

        return Project::where('name', $input['name'])->firstOrFail();
    }

    public function test_a_saved_project_comes_back_with_its_shape_moved_to_the_new_start_date(): void
    {
        $source = Project::factory()->for($this->organization)->create(['start_date' => '2027-01-01', 'budget_santim' => 0]);
        $categories = BudgetCategory::orderBy('position')->get()->keyBy('name');
        Budget::revise($source, [$categories['Materials']->id => 60_000_00, $categories['Labour']->id => 40_000_00]);

        $milestone = $source->milestones()->create(['name' => 'Foundation', 'due_date' => '2027-02-01']);
        $label = Label::factory()->for($this->organization)->create(['name' => 'Safety']);
        $dig = Task::factory()->for($source)->create(['title' => 'Dig', 'start_date' => '2027-01-02', 'due_date' => '2027-01-10', 'milestone_id' => $milestone->id, 'assignee_id' => $this->owner->id, 'status' => 'done', 'estimated_cost_santim' => 5_000_00]);
        $pour = Task::factory()->for($source)->create(['title' => 'Pour', 'due_date' => '2027-01-20']);
        $check = $source->tasks()->make(['title' => 'Check pour', 'estimated_cost_santim' => 0]);
        $check->parent_id = $pour->id;
        $check->save();
        Dependencies::add($pour, $dig);
        $dig->labels()->attach($label->id);
        $floor = CustomField::forceCreate(['organization_id' => $this->organization->id, 'project_id' => $source->id, 'name' => 'Floor', 'type' => 'text']);
        CustomFieldValue::create(['task_id' => $dig->id, 'custom_field_id' => $floor->id, 'value' => 'G']);
        $source->automations()->forceCreate(['organization_id' => $this->organization->id, 'trigger' => 'task_created', 'action' => 'label', 'action_value' => (string) $label->id]);
        $source->automations()->forceCreate(['organization_id' => $this->organization->id, 'trigger' => 'task_created', 'action' => 'assign', 'action_value' => (string) $this->owner->id]);

        $this->post("/orgs/{$this->organization->id}/projects/{$source->id}/save-as-template", ['name' => 'Small building'])->assertRedirect();
        $template = ProjectTemplate::firstOrFail();

        $new = $this->create(['name' => 'Second building', 'start_date' => '2027-06-01', 'template' => 'org:'.$template->id, 'budget' => '200000']);

        $tasks = $new->tasks()->orderBy('number')->get()->keyBy('title');
        $this->assertSame(['Dig', 'Pour', 'Check pour'], $tasks->keys()->all());
        $this->assertSame(['2027-06-02', '2027-06-10', 'todo', null, 5_000_00], [$tasks['Dig']->start_date->toDateString(), $tasks['Dig']->due_date->toDateString(), $tasks['Dig']->status->value, $tasks['Dig']->assignee_id, $tasks['Dig']->estimated_cost_santim]);
        $this->assertSame($tasks['Pour']->id, $tasks['Check pour']->parent_id);
        $this->assertSame([$tasks['Dig']->id], $tasks['Pour']->prerequisites()->pluck('tasks.id')->all());
        $this->assertSame('2027-07-02', $new->milestones()->first()->due_date->toDateString());
        $this->assertSame($new->milestones()->first()->id, $tasks['Dig']->milestone_id);
        $this->assertSame(['Safety'], $tasks['Dig']->labels()->pluck('name')->all());
        $this->assertSame(1, Label::count(), 'the existing label is reused');
        $newFloor = CustomField::where('project_id', $new->id)->firstOrFail();
        $this->assertSame('G', CustomFieldValue::where('task_id', $tasks['Dig']->id)->where('custom_field_id', $newFloor->id)->value('value'));
        $this->assertSame(['label'], Automation::where('project_id', $new->id)->pluck('action')->all(), 'rules that assign people are not kept');

        // The total typed in is kept and split 60 / 40 as in the source.
        $lines = $new->fresh()->budgetLines()->with('category')->get()->mapWithKeys(fn ($l) => [$l->category->name => $l->amount_santim])->all();
        $this->assertSame(['Materials' => 120_000_00, 'Labour' => 80_000_00], collect($lines)->sortKeysDesc()->all());
        $this->assertSame(200_000_00, $new->fresh()->budget_santim);
    }

    public function test_a_built_in_template_is_made_in_the_persons_language(): void
    {
        $this->owner->forceFill(['locale' => 'am'])->save();

        $project = $this->create(['name' => 'Bahir Dar office', 'start_date' => '2027-01-01', 'template' => 'builtin:building', 'budget' => '1000000']);

        $this->assertSame(13, $project->tasks()->count());
        $this->assertTrue($project->tasks()->where('title', 'ቁፋሮ')->exists());
        $this->assertSame(['ዲዛይንና ፈቃድ ጸድቋል', '2027-01-31'], [$project->milestones()->orderBy('position')->first()->name, $project->milestones()->orderBy('position')->first()->due_date->toDateString()]);
        $this->assertSame(1_000_000_00, (int) $project->fresh()->budgetLines()->sum('amount_santim'));
        $this->assertSame(450_000_00, $project->fresh()->budgetLines()->whereHas('category', fn ($c) => $c->where('name', 'Materials'))->value('amount_santim'));
        $this->assertSame(3, CustomField::where('project_id', $project->id)->count());
    }

    public function test_templates_are_checked_and_only_managers_save_or_delete_them(): void
    {
        $this->post("/orgs/{$this->organization->id}/projects", ['name' => 'X', 'budget' => '0', 'template' => 'builtin:nope'])->assertSessionHasErrors('template');
        $this->post("/orgs/{$this->organization->id}/projects", ['name' => 'Y', 'budget' => '0', 'template' => 'org:999999'])->assertSessionHasErrors('template');
        $this->assertSame(0, Project::count());

        $project = Project::factory()->for($this->organization)->create();
        $member = $this->addMember($this->organization, User::factory()->create());
        $this->actingAs($member)->post("/orgs/{$this->organization->id}/projects/{$project->id}/save-as-template", ['name' => 'Mine'])->assertForbidden();
        $this->get("/orgs/{$this->organization->id}/templates")->assertOk()->assertSee('Building construction')->assertSee('NGO programme');

        $this->actingAs($this->owner)->post("/orgs/{$this->organization->id}/projects/{$project->id}/save-as-template", ['name' => 'Mine'])->assertRedirect();
        $this->delete("/orgs/{$this->organization->id}/templates/".ProjectTemplate::firstOrFail()->id)->assertRedirect();
        $this->assertSame(0, ProjectTemplate::count());
    }
}
