<?php

namespace Tests\Feature\Tasks;

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Label;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskImport;
use App\Models\User;
use App\Support\Tasks\TaskImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Importing a CSV task list into a project. */
class TaskImportTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $almaz;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake((string) config('tracker.attachments_disk'));
        $this->organization = Organization::factory()->create();
        $this->owner = $this->addMember($this->organization, User::factory()->create(), Role::Owner);
        $this->almaz = $this->addMember($this->organization, User::factory()->create(['name' => 'Almaz Bekele', 'email' => 'almaz@example.et']));
        $this->project = Project::factory()->for($this->organization)->create();
        $this->actingAs($this->owner);
    }

    private function url(string $suffix = ''): string
    {
        return "/orgs/{$this->organization->id}/projects/{$this->project->id}/import{$suffix}";
    }

    private function upload(string $csv, string $name = 'tasks.csv'): TaskImport
    {
        $this->post($this->url(), ['file' => UploadedFile::fake()->createWithContent($name, $csv)])->assertRedirect();

        return TaskImport::latest('id')->firstOrFail();
    }

    public function test_an_asana_export_is_matched_checked_and_imported_in_one_go(): void
    {
        $floor = CustomField::forceCreate(['organization_id' => $this->organization->id, 'project_id' => $this->project->id, 'name' => 'Floor', 'type' => 'select', 'options' => ['G', 'G+1']]);
        Label::factory()->for($this->organization)->create(['name' => 'Safety']);

        $csv = "\xEF\xBB\xBFName,Notes,Assignee Email,Start Date,Due Date,Tags,Section/Column,Priority,Floor,Ignored\n"
            ."Pour slab,Use C25,almaz@example.et,2027-01-04,2027-01-10,\"Safety, Concrete\",Done,High,G+1,x\n"
            ."Order rebar,,kebede@nowhere.et,,15/01/2027,,In progress,,,y\n";

        $import = $this->upload($csv);
        $this->assertSame([0 => 'title', 1 => 'description', 2 => 'assignee', 3 => 'start_date', 4 => 'due_date', 5 => 'labels', 6 => 'status', 7 => 'priority', 8 => 'field:'.$floor->id], $import->mapping);
        $this->assertSame(2, $import->rows);

        $this->get($this->url("/{$import->id}"))->assertOk()
            ->assertSee('2 tasks are ready to be added.')
            ->assertSee('kebede@nowhere.et is not a member, so the task is unassigned.');

        $this->post($this->url("/{$import->id}/confirm"))->assertRedirect(); // the queue runs at once in tests

        $tasks = $this->project->tasks()->orderBy('number')->get();
        $this->assertSame(['Pour slab', 'Order rebar'], $tasks->pluck('title')->all());
        [$pour, $rebar] = $tasks;
        $this->assertSame(['done', 'high', $this->almaz->id, '2027-01-04', '2027-01-10', $this->owner->id], [$pour->status->value, $pour->priority->value, $pour->assignee_id, $pour->start_date->toDateString(), $pour->due_date->toDateString(), $pour->created_by]);
        $this->assertNotNull($pour->completed_at);
        $this->assertSame(['in_progress', null, '2027-01-15'], [$rebar->status->value, $rebar->assignee_id, $rebar->due_date->toDateString()]);
        $this->assertSame(['Concrete', 'Safety'], $pour->labels()->orderBy('name')->pluck('name')->all());
        $this->assertSame(2, Label::count(), 'Safety reused, Concrete made');
        $this->assertSame('G+1', CustomFieldValue::where('task_id', $pour->id)->value('value'));

        // One audit entry for the import, none per task.
        $this->assertSame(1, AuditEvent::where('action', 'project.tasks_imported')->count());
        $this->assertSame(0, AuditEvent::where('action', 'task.created')->count());

        $import->refresh();
        $this->assertSame(['done', 2], [$import->status, $import->created_tasks]);
        Storage::disk((string) config('tracker.attachments_disk'))->assertMissing($import->path);
        $this->get($this->url("/{$import->id}"))->assertSee('2 tasks were added to the project.');
        $this->post($this->url("/{$import->id}/confirm"))->assertNotFound();
    }

    public function test_rows_that_would_lose_data_stop_the_import_until_fixed(): void
    {
        $import = $this->upload("Title;Due date;Cost\nGood row;2027-01-04;1500\n;2027-01-05;\nBad date;31/02/2027;\nBad cost;;lots\n");

        $this->get($this->url("/{$import->id}"))->assertOk()
            ->assertSee('Line 3:')->assertSee('There is no title.')
            ->assertSee('The date &quot;31/02/2027&quot; cannot be read.', false)
            ->assertSee('The cost &quot;lots&quot; is not an amount in Birr.', false)
            ->assertDontSee('Add 4 tasks');

        $this->post($this->url("/{$import->id}/confirm"))->assertSessionHasErrors('mapping');
        $this->assertSame(0, Task::count());
    }

    public function test_the_person_can_change_the_matching_and_the_date_order(): void
    {
        $import = $this->upload("What,When\nSurvey,03/04/2027\n");
        $this->assertSame([], $import->mapping);

        $this->post($this->url("/{$import->id}/confirm"))->assertSessionHasErrors('mapping');

        $this->put($this->url("/{$import->id}"), ['mapping' => ['title', 'due_date'], 'date_order' => 'mdy'])->assertRedirect();
        $this->put($this->url("/{$import->id}"), ['mapping' => ['title', 'title'], 'date_order' => 'mdy'])->assertSessionHasErrors('mapping');
        $this->put($this->url("/{$import->id}"), ['mapping' => ['title', 'secret_column'], 'date_order' => 'mdy'])->assertSessionHasErrors('mapping.1');

        $this->post($this->url("/{$import->id}/confirm"))->assertRedirect();
        $this->assertSame('2027-03-04', Task::firstOrFail()->due_date->toDateString());
    }

    public function test_dates_statuses_and_priorities_from_other_tools_are_understood(): void
    {
        $this->assertSame('2027-01-04', TaskImporter::date('04/01/2027'));
        $this->assertSame('2027-04-01', TaskImporter::date('04/01/2027', 'mdy'));
        $this->assertSame('2027-01-04', TaskImporter::date('4 Jan 2027'));
        $this->assertSame('2027-01-04', TaskImporter::date('04/Jan/27 9:00 AM'));
        $this->assertSame('2027-01-04', TaskImporter::date('2027-01-04T10:00:00.000Z'));
        $this->assertNull(TaskImporter::date('soon'));
        $this->assertSame('done', TaskImporter::status('Resolved')->value);
        $this->assertSame('todo', TaskImporter::status('Backlog')->value);
        $this->assertSame('high', TaskImporter::priority('Highest')->value);
    }

    public function test_only_managers_import_and_a_non_csv_file_is_refused(): void
    {
        $this->post($this->url(), ['file' => UploadedFile::fake()->create('plan.pdf', 10, 'application/pdf')])->assertSessionHasErrors('file');

        $this->actingAs($this->almaz)->get($this->url())->assertForbidden();
        $this->post($this->url(), ['file' => UploadedFile::fake()->createWithContent('t.csv', "Title\nA\n")])->assertForbidden();
        $this->assertSame(0, TaskImport::count());
    }
}
