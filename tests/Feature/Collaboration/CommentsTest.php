<?php

namespace Tests\Feature\Collaboration;

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Comment;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\Collaboration\Mentions;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommentsTest extends TestCase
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
        $this->owner = $this->addMember($this->organization, User::factory()->create(), Role::Owner);
        $this->admin = $this->addMember($this->organization, User::factory()->create(), Role::Admin);
        $this->member = $this->addMember($this->organization, User::factory()->create(['name' => 'Dawit Bekele', 'email' => 'dawit@example.com']), Role::Member);
        $this->viewer = $this->addMember($this->organization, User::factory()->create(), Role::Viewer);
        $this->project = Project::factory()->for($this->organization)->create();
        $this->task = Task::factory()->for($this->project)->create();
    }

    private function url(string $path = '', ?Task $task = null): string
    {
        $task ??= $this->task;

        return "/orgs/{$this->organization->id}/projects/{$task->project_id}/tasks/{$task->id}/comments{$path}";
    }

    private function commentBy(User $author, string $body = 'First comment', ?Task $task = null): Comment
    {
        return Comment::factory()->for($task ?? $this->task)->create(['user_id' => $author->id, 'body' => $body]);
    }

    /** The comments partial as the task page would include it for this user. */
    private function render(User $user): string
    {
        $this->actingAs($user);
        $role = $user->roleIn($this->organization);

        return Tenant::run($this->organization, fn () => view('tasks.partials.comments', [
            'organization' => $this->organization,
            'project' => $this->project,
            'task' => $this->task,
            'role' => $role,
        ])->render());
    }

    public function test_every_writer_can_comment_and_it_is_audited_without_the_body(): void
    {
        foreach ([$this->owner, $this->admin, $this->member] as $user) {
            $this->actingAs($user)
                ->post($this->url(), ['body' => "Top secret words from {$user->id}"])
                ->assertRedirect(route('tasks.show', [$this->organization, $this->project, $this->task]).'#comments')
                ->assertSessionHas('status');

            $comment = Comment::where('user_id', $user->id)->sole();
            $this->assertSame($this->task->id, $comment->task_id);
            $this->assertSame($this->organization->id, $comment->organization_id);
            $this->assertNull($comment->edited_at);
        }

        $events = AuditEvent::where('action', 'comment.created')->get();
        $this->assertCount(3, $events);
        $this->assertSame($this->project->id, $events[0]->project_id);
        $this->assertSame($this->task->reference(), $events[0]->subject_label);
        $this->assertStringNotContainsString('Top secret', $events->toJson());
    }

    public function test_the_author_and_ownership_never_come_from_the_request(): void
    {
        $otherTask = Task::factory()->for($this->project)->create();

        $this->actingAs($this->member)->post($this->url(), [
            'body' => 'Mine',
            'user_id' => $this->admin->id,
            'task_id' => $otherTask->id,
            'organization_id' => Organization::factory()->create()->id,
        ])->assertRedirect();

        $comment = Comment::sole();
        $this->assertSame($this->member->id, $comment->user_id);
        $this->assertSame($this->task->id, $comment->task_id);
        $this->assertSame($this->organization->id, $comment->organization_id);
    }

    public function test_a_comment_needs_a_body_of_at_most_5000_characters(): void
    {
        $this->actingAs($this->member);

        $this->post($this->url(), ['body' => ''])->assertSessionHasErrors('body');
        $this->post($this->url(), ['body' => str_repeat('a', 5001)])->assertSessionHasErrors('body');
        $this->assertSame(0, Comment::count());

        $this->post($this->url(), ['body' => str_repeat('a', 5000)])->assertSessionHasNoErrors();
        $this->assertSame(1, Comment::count());
    }

    public function test_a_viewer_reads_comments_but_cannot_post_edit_or_delete(): void
    {
        $comment = $this->commentBy($this->member);
        // Written before this person was made a viewer.
        $own = $this->commentBy($this->viewer, 'Viewer wrote this');

        $this->actingAs($this->viewer);
        $this->post($this->url(), ['body' => 'Hello'])->assertForbidden();
        $this->put($this->url("/{$comment->id}"), ['body' => 'Changed'])->assertForbidden();
        $this->delete($this->url("/{$comment->id}"))->assertForbidden();
        $this->put($this->url("/{$own->id}"), ['body' => 'Changed'])->assertForbidden();
        $this->delete($this->url("/{$own->id}"))->assertForbidden();

        $this->assertSame(2, Comment::count());
        $this->assertSame('First comment', $comment->fresh()->body);

        $html = $this->render($this->viewer);
        $this->assertStringContainsString('First comment', $html);
        $this->assertStringContainsString('Viewer wrote this', $html);
        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringNotContainsString('<textarea', $html);
    }

    public function test_only_the_author_edits_a_comment(): void
    {
        $comment = $this->commentBy($this->member);

        foreach ([$this->owner, $this->admin] as $user) {
            $this->actingAs($user)->put($this->url("/{$comment->id}"), ['body' => 'Changed'])->assertForbidden();
        }
        $this->assertSame('First comment', $comment->fresh()->body);
        $this->assertNull($comment->fresh()->edited_at);

        $this->actingAs($this->member)
            ->put($this->url("/{$comment->id}"), ['body' => 'Changed by me'])
            ->assertRedirect(route('tasks.show', [$this->organization, $this->project, $this->task]).'#comments');

        $this->assertSame('Changed by me', $comment->fresh()->body);
        $this->assertNotNull($comment->fresh()->edited_at);

        $this->actingAs($this->member)->put($this->url("/{$comment->id}"), ['body' => ''])
            ->assertSessionHasErrorsIn("comment_{$comment->id}", 'body');
        $this->assertSame('Changed by me', $comment->fresh()->body);
    }

    public function test_the_author_or_a_manager_deletes_a_comment(): void
    {
        $byMember = $this->commentBy($this->member);
        $byAdmin = $this->commentBy($this->admin);
        $another = $this->commentBy($this->member);
        $other = $this->addMember($this->organization, User::factory()->create(), Role::Member);

        // Another ordinary member cannot.
        $this->actingAs($other)->delete($this->url("/{$byMember->id}"))->assertForbidden();
        $this->actingAs($this->member)->delete($this->url("/{$byAdmin->id}"))->assertForbidden();
        $this->assertSame(3, Comment::count());

        $this->actingAs($this->member)->delete($this->url("/{$byMember->id}"))->assertRedirect();
        $this->actingAs($this->admin)->delete($this->url("/{$another->id}"))->assertRedirect();
        $this->actingAs($this->owner)->delete($this->url("/{$byAdmin->id}"))->assertRedirect();

        $this->assertSame(0, Comment::count());
        // Soft deleted: the rows are kept.
        $this->assertSame(3, Comment::withTrashed()->count());
        $this->assertSame(3, AuditEvent::where('action', 'comment.deleted')->where('project_id', $this->project->id)->count());

        // A deleted comment is gone from the page and from the routes.
        $this->actingAs($this->member)->put($this->url("/{$byMember->id}"), ['body' => 'Back'])->assertNotFound();
        $this->assertStringNotContainsString('First comment', $this->render($this->member));
    }

    public function test_a_comment_id_from_another_task_or_organization_is_not_found(): void
    {
        $otherTask = Task::factory()->for($this->project)->create();
        $elsewhere = $this->commentBy($this->member, 'On another task', $otherTask);

        $foreign = Organization::factory()->create();
        $this->addMember($foreign, $this->member, Role::Owner);
        $foreignTask = Task::factory()->for(Project::factory()->for($foreign))->create();
        $foreignComment = $this->commentBy($this->member, 'In another organization', $foreignTask);

        $this->actingAs($this->member);

        foreach ([$elsewhere, $foreignComment] as $comment) {
            $this->put($this->url("/{$comment->id}"), ['body' => 'Hijacked'])->assertNotFound();
            $this->delete($this->url("/{$comment->id}"))->assertNotFound();
            $this->assertNotSame('Hijacked', $comment->fresh()->body);
        }

        // Another organization's task under this organization's URL.
        $this->post("/orgs/{$this->organization->id}/projects/{$this->project->id}/tasks/{$foreignTask->id}/comments", ['body' => 'Planted'])->assertNotFound();
        $this->assertSame(2, Comment::count());
    }

    public function test_a_user_of_another_organization_gets_404(): void
    {
        $comment = $this->commentBy($this->member);
        $outsider = User::factory()->create();
        $this->organizationWith($outsider);

        $this->actingAs($outsider);
        $this->post($this->url(), ['body' => 'Hello'])->assertNotFound();
        $this->put($this->url("/{$comment->id}"), ['body' => 'Changed'])->assertNotFound();
        $this->delete($this->url("/{$comment->id}"))->assertNotFound();

        $this->assertSame('First comment', $comment->fresh()->body);
        $this->assertSame(1, Comment::count());
    }

    public function test_the_body_is_escaped_and_line_breaks_are_kept(): void
    {
        $this->actingAs($this->member)->post($this->url(), ['body' => "<script>alert(1)</script>\nSecond line <b>bold</b> @Dawit Bekele <img src=x onerror=alert(2)>"])->assertRedirect();

        $html = $this->render($this->admin);

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<b>bold</b>', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;<br>', $html);
        $this->assertStringContainsString('<span class="mention font-semibold text-accent">@Dawit Bekele</span>', $html);
    }

    public function test_the_partial_shows_each_person_only_what_they_may_do(): void
    {
        $comment = $this->commentBy($this->member, 'Poured the slab');
        $comment->forceFill(['created_at' => '2026-03-01 09:30:00', 'edited_at' => '2026-03-01 10:00:00'])->save();
        $this->member->forceFill(['timezone' => 'Africa/Addis_Ababa'])->save();

        $update = route('comments.update', [$this->organization, $this->project, $this->task, $comment]);
        $store = route('comments.store', [$this->organization, $this->project, $this->task]);

        // The author: edit, delete and add. Times in their own time zone (UTC+3), oldest first.
        $this->commentBy($this->admin, 'Later reply');
        $html = $this->render($this->member->fresh());
        $this->assertStringContainsString('id="comments"', $html);
        $this->assertStringContainsString('Dawit Bekele', $html);
        $this->assertStringContainsString('1 Mar 2026 12:30', $html);
        $this->assertStringContainsString('edited', $html);
        $this->assertLessThan(strpos($html, 'Later reply'), strpos($html, 'Poured the slab'));
        $this->assertSame(1, substr_count($html, 'name="_method" value="PUT"'));
        $this->assertSame(1, substr_count($html, 'name="_method" value="DELETE"'));
        $this->assertSame(2, substr_count($html, 'action="'.$update.'"'));
        $this->assertStringContainsString('action="'.$store.'"', $html);

        // An admin: may delete it (and their own), may not edit it.
        $html = $this->render($this->admin);
        $this->assertSame(1, substr_count($html, 'action="'.$update.'"'));
        $this->assertSame(1, substr_count($html, 'name="_method" value="PUT"'));
        $this->assertSame(2, substr_count($html, 'name="_method" value="DELETE"'));
        $this->assertStringContainsString('action="'.$store.'"', $html);
    }

    public function test_the_partial_has_an_empty_state(): void
    {
        $this->assertStringContainsString('No comments yet.', $this->render($this->member));
    }

    public function test_mentions_resolve_by_name_and_by_email_prefix(): void
    {
        $sara = $this->addMember($this->organization, User::factory()->create(['name' => 'Sara', 'email' => 'sara.t@example.com']));
        $mentions = Mentions::for($this->organization);

        $ids = fn (string $text) => $mentions->users($text)->pluck('id')->sort()->values()->all();

        $this->assertSame([$this->member->id], $ids('Please check, @dawit bekele.'));
        $this->assertSame([$this->member->id], $ids("@DAWIT\ncan you look?"));
        $this->assertSame([$sara->id], $ids('cc @sara.t'));
        $this->assertSame([$sara->id], $ids('(@Sara)'));
        $this->assertSame([$this->member->id, $sara->id], $ids('@sara and @Dawit Bekele and @sara again'));

        // Not mentions: part of a longer word, an email address, an unknown name.
        $this->assertSame([], $ids('@dawitb @saras'));
        $this->assertSame([], $ids('write to someone@dawit or x@sara.t'));
        $this->assertSame([], $ids('@nobody @ dawit'));
        $this->assertSame([], $ids('no mentions here'));
    }

    public function test_the_longest_mention_wins(): void
    {
        $short = $this->addMember($this->organization, User::factory()->create(['name' => 'Sara', 'email' => 's1@example.com']));
        $long = $this->addMember($this->organization, User::factory()->create(['name' => 'Sara Tesfaye', 'email' => 's2@example.com']));
        $mentions = Mentions::for($this->organization);

        $this->assertSame([$long->id], $mentions->users('@Sara Tesfaye knows')->pluck('id')->all());
        $this->assertSame([$short->id], $mentions->users('@Sara Tesfay knows')->pluck('id')->all());
        $this->assertSame('<span class="mention font-semibold text-accent">@sara tesfaye</span>!', (string) $mentions->html('@sara tesfaye!'));
    }

    public function test_mentions_never_resolve_to_someone_outside_the_organization(): void
    {
        $outsider = User::factory()->create(['name' => 'Hana Outsider', 'email' => 'hana@example.com']);
        $this->organizationWith($outsider);

        $mentions = Mentions::for($this->organization);

        $this->assertSame([], $mentions->users('@Hana Outsider and @hana')->all());
        $this->assertSame('@Hana Outsider', (string) $mentions->html('@Hana Outsider'));

        // Inside a request, with row-level security on, the same holds.
        $this->actingAs($this->admin)->post($this->url(), ['body' => 'Hello @Hana Outsider and @dawit'])->assertRedirect();
        $html = $this->render($this->admin);
        $this->assertStringContainsString('<span class="mention font-semibold text-accent">@dawit</span>', $html);
        $this->assertStringNotContainsString('@Hana Outsider</span>', $html);
    }

    public function test_highlighted_html_is_always_escaped(): void
    {
        $evil = $this->addMember($this->organization, User::factory()->create(['name' => '<i>Evil</i> "Name"', 'email' => 'evil@example.com']));
        $mentions = Mentions::for($this->organization);

        $this->assertSame([$evil->id], $mentions->users('hi @<i>Evil</i> "Name"')->pluck('id')->all());
        $this->assertSame(
            'a &lt;b&gt; <span class="mention font-semibold text-accent">@&lt;i&gt;Evil&lt;/i&gt; &quot;Name&quot;</span> &amp; c<br>'."\n".'d',
            (string) $mentions->html("a <b> @<i>Evil</i> \"Name\" & c\nd"),
        );
    }
}
