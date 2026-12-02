<?php

namespace Tests\Feature\Projects;

use App\Enums\Role;
use App\Models\Document;
use App\Models\DocumentRevision;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\ActivityNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Project documents written in Markdown, with their history. */
class DocumentsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $almaz;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->owner = $this->addMember($this->organization, User::factory()->create(['name' => 'Kebede Owner']), Role::Owner);
        $this->almaz = $this->addMember($this->organization, User::factory()->create(['name' => 'Almaz Bekele']));
        $this->project = Project::factory()->for($this->organization)->create(['code' => 'FHE']);
    }

    private function url(string $suffix = ''): string
    {
        return "/orgs/{$this->organization->id}/projects/{$this->project->id}/docs{$suffix}";
    }

    private function make(string $title, string $body, array $extra = []): Document
    {
        $this->post($this->url(), ['title' => $title, 'body' => $body] + $extra)->assertSessionHasNoErrors();

        return Document::where('title', $title)->firstOrFail();
    }

    public function test_markdown_is_shown_formatted_task_references_link_and_html_is_never_run(): void
    {
        $task = Task::factory()->for($this->project)->create();
        $this->actingAs($this->almaz);

        $document = $this->make('Site meeting 4 Jan', "# Decisions\n\n- Start **FHE-1** on Monday\n- FHE-999 does not exist\n\n<script>alert(1)</script>\n\n[bad](javascript:alert(2)) <img src=x onerror=alert(3)>\n\n| A | B |\n|---|---|\n| 1 | 2 |");

        $page = $this->get($this->url("/{$document->id}"))->assertOk();
        $page->assertSee('<h1>Decisions</h1>', false)->assertSee('<strong>', false)->assertSee('<table>', false);
        $page->assertSee("/tasks/{$task->id}\">FHE-1</a>", false)->assertSee('FHE-999 does not exist');
        $page->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('javascript:alert(2)', false)->assertDontSee('<img src=x', false);
        $page->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);

        $this->get($this->url())->assertSee('Site meeting 4 Jan');
        $this->get("/orgs/{$this->organization->id}/search?q=Decisions")->assertSee('Site meeting 4 Jan');
    }

    public function test_a_save_from_an_old_version_is_refused_instead_of_overwriting(): void
    {
        $this->actingAs($this->almaz);
        $document = $this->make('Method statement', 'First text');

        // Both open version 1. The owner saves first.
        $this->actingAs($this->owner)->put($this->url("/{$document->id}"), ['title' => 'Method statement', 'body' => 'The owner changed this', 'version' => 1])->assertSessionHasNoErrors();

        $this->actingAs($this->almaz)->put($this->url("/{$document->id}"), ['title' => 'Method statement', 'body' => 'Almaz changed this', 'version' => 1])
            ->assertSessionHasErrors('body');
        $this->assertStringContainsString('Kebede Owner saved this page while you were editing', session('errors')->first('body'));
        $this->assertSame(['The owner changed this', 2], [$document->fresh()->body, $document->fresh()->version]);

        // Starting from the latest version, the save goes through.
        $this->put($this->url("/{$document->id}"), ['title' => 'Method statement', 'body' => "The owner changed this\n\nAlmaz added this", 'version' => 2])->assertSessionHasNoErrors();
        $this->assertSame(3, $document->fresh()->version);
    }

    public function test_every_version_is_kept_and_an_old_one_can_be_brought_back(): void
    {
        $this->actingAs($this->almaz);
        $document = $this->make('Spec', 'Version one');
        $this->put($this->url("/{$document->id}"), ['title' => 'Spec', 'body' => 'Version two', 'version' => 1]);
        $this->put($this->url("/{$document->id}"), ['title' => 'Spec', 'body' => 'Version two', 'version' => 2]); // nothing changed: no new version

        $this->assertSame([2, 1], DocumentRevision::where('document_id', $document->id)->orderByDesc('version')->pluck('version')->all());
        $this->get($this->url("/{$document->id}/history"))->assertOk()->assertSee('Almaz Bekele');
        $this->get($this->url("/{$document->id}/history/1"))->assertOk()->assertSee('Version one')->assertSee('Bring this version back');

        $this->post($this->url("/{$document->id}/history/1"))->assertRedirect();
        $this->assertSame(['Version one', 3], [$document->fresh()->body, $document->fresh()->version]);
        $this->assertSame(3, DocumentRevision::count());
    }

    public function test_a_member_mentioned_in_a_document_is_told_once(): void
    {
        Notification::fake();
        $this->actingAs($this->owner);

        $mention = '@Almaz Bekele';

        $document = $this->make('Minutes', "Action for {$mention}: order rebar");
        Notification::assertSentToTimes($this->almaz, ActivityNotification::class, 1);

        // Saving again with the same mention does not tell them again.
        $this->put($this->url("/{$document->id}"), ['title' => 'Minutes', 'body' => "Action for {$mention}: order rebar and cement", 'version' => 1])->assertSessionHasNoErrors();
        Notification::assertSentToTimes($this->almaz, ActivityNotification::class, 1);
    }

    public function test_pages_nest_one_level_and_viewers_only_read(): void
    {
        $this->actingAs($this->almaz);
        $parent = $this->make('Procedures', 'Top');
        $child = $this->make('Concrete pouring', 'Under', ['parent_id' => $parent->id]);
        $this->assertSame($parent->id, $child->parent_id);

        $this->post($this->url(), ['title' => 'Too deep', 'body' => '', 'parent_id' => $child->id])->assertSessionHasErrors('parent_id');
        $this->put($this->url("/{$parent->id}"), ['title' => 'Procedures', 'body' => 'Top', 'version' => 1, 'parent_id' => $child->id])->assertSessionHasErrors('parent_id');

        $otherProject = Project::factory()->for($this->organization)->create();
        $this->get("/orgs/{$this->organization->id}/projects/{$otherProject->id}/docs/{$parent->id}")->assertNotFound();

        $viewer = $this->addMember($this->organization, User::factory()->create(), Role::Viewer);
        $this->actingAs($viewer)->get($this->url("/{$parent->id}"))->assertOk()->assertDontSee('Delete page');
        $this->put($this->url("/{$parent->id}"), ['title' => 'Hacked', 'body' => 'x', 'version' => 1])->assertForbidden();
        $this->delete($this->url("/{$parent->id}"))->assertForbidden();

        // Another member cannot delete someone else's page; the author and managers can.
        $other = $this->addMember($this->organization, User::factory()->create());
        $this->actingAs($other)->delete($this->url("/{$parent->id}"))->assertForbidden();
        $this->actingAs($this->owner)->delete($this->url("/{$parent->id}"))->assertRedirect();
        $this->assertNull($child->fresh()->parent_id, 'the page under it moves to the top');
    }
}
