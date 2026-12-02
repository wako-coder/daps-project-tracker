<?php

namespace Tests\Feature\Projects;

use App\Enums\Role;
use App\Models\Attachment;
use App\Models\Comment;
use App\Models\Expense;
use App\Models\GuestInvitation;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectGuest;
use App\Models\Task;
use App\Models\User;
use App\Notifications\GuestInvited;
use App\Support\Projects\Documents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Guests: people outside the organization who follow one project, and nothing else. */
class GuestAccessTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $client;

    private Project $project;

    private Project $otherProject;

    private Task $task;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->organization = Organization::factory()->create(['name' => 'Gondar Builders']);
        $this->onPlan($this->organization, 'team');
        $this->owner = $this->addMember($this->organization, User::factory()->create(['name' => 'Kebede Owner']), Role::Owner);
        $this->client = User::factory()->create(['name' => 'Hanna Client', 'email' => 'hanna@client.et']);
        $this->project = Project::factory()->for($this->organization)->create(['name' => 'Fasil Hotel', 'budget_santim' => 987_654_00]);
        $this->otherProject = Project::factory()->for($this->organization)->create(['name' => 'Secret Villa']);
        $this->task = Task::factory()->for($this->project)->create(['title' => 'Pour slab', 'estimated_cost_santim' => 123_456_00]);
    }

    private function url(string $suffix = ''): string
    {
        return "/orgs/{$this->organization->id}/projects/{$this->project->id}/guests{$suffix}";
    }

    /** Invite the client and accept; returns the invitation link. */
    private function shareWithClient(bool $canComment = false): string
    {
        $this->actingAs($this->owner)->post($this->url(), ['email' => 'Hanna@Client.et', 'can_comment' => $canComment ? 1 : 0])->assertSessionHasNoErrors();
        $link = session('guest_link');
        $this->actingAs($this->client)->post(parse_url($link, PHP_URL_PATH))->assertRedirect("/shared/{$this->project->id}");

        return $link;
    }

    public function test_an_invited_guest_follows_the_project_and_sees_no_money(): void
    {
        $link = $this->shareWithClient();
        Notification::assertSentOnDemand(GuestInvited::class, fn ($n) => $n->url === $link && $n->project === 'Fasil Hotel');
        $this->assertSame(0, GuestInvitation::count(), 'an invitation works once');
        $this->assertNull($this->client->roleIn($this->organization), 'a guest is not a member');

        $this->get('/shared')->assertOk()->assertSee('Fasil Hotel')->assertSee('Gondar Builders')->assertDontSee('Secret Villa');
        $this->get("/shared/{$this->project->id}")->assertOk()->assertSee('Pour slab')
            ->assertDontSee('987,654')->assertDontSee('123,456')->assertDontSee('ETB');
        $this->get("/shared/{$this->project->id}/tasks/{$this->task->id}")->assertOk()->assertSee('Pour slab')
            ->assertDontSee('123,456')->assertDontSee('ETB');

        // The project's documents, but not another project's.
        $minutes = Documents::create($this->project, 'Site minutes', '**Agreed** dates', null, $this->owner);
        $secret = Documents::create($this->otherProject, 'Secret plan', 'x', null, $this->owner);
        $this->get("/shared/{$this->project->id}")->assertSee('Site minutes');
        $this->get("/shared/{$this->project->id}/docs/{$minutes->id}")->assertOk()->assertSee('<strong>Agreed</strong>', false);
        $this->get("/shared/{$this->project->id}/docs/{$secret->id}")->assertNotFound();
    }

    public function test_a_guest_reaches_nothing_else_of_the_organization(): void
    {
        $this->shareWithClient();
        $org = "/orgs/{$this->organization->id}";

        foreach (['', '/projects', "/projects/{$this->project->id}", "/projects/{$this->project->id}/budget", "/projects/{$this->project->id}/tasks/{$this->task->id}",
            "/projects/{$this->project->id}/time", '/expenses', '/audit-log', '/workload', '/settings/integrations'] as $path) {
            $this->get($org.$path)->assertNotFound();
        }

        // Another project of the same organization, and a task reached through the wrong project.
        $secret = Task::factory()->for($this->otherProject)->create(['title' => 'Secret task']);
        $this->get("/shared/{$this->otherProject->id}")->assertNotFound();
        $this->get("/shared/{$this->project->id}/tasks/{$secret->id}")->assertNotFound();
        $this->post("/shared/{$this->otherProject->id}/tasks/{$secret->id}/comments", ['body' => 'hi'])->assertNotFound();
    }

    public function test_a_guest_downloads_task_files_but_never_expense_receipts(): void
    {
        Storage::fake('local');
        $this->shareWithClient();
        Storage::disk('local')->put('org-1/a.pdf', 'drawing');
        Storage::disk('local')->put('org-1/r.pdf', 'receipt');

        $file = Attachment::forceCreate(['organization_id' => $this->organization->id, 'attachable_type' => 'task', 'attachable_id' => $this->task->id, 'project_id' => $this->project->id, 'disk' => 'local', 'path' => 'org-1/a.pdf', 'original_name' => 'drawing.pdf', 'mime' => 'application/pdf', 'size_bytes' => 7]);
        $expense = Expense::factory()->for($this->project)->create();
        $receipt = Attachment::forceCreate(['organization_id' => $this->organization->id, 'attachable_type' => 'expense', 'attachable_id' => $expense->id, 'project_id' => $this->project->id, 'disk' => 'local', 'path' => 'org-1/r.pdf', 'original_name' => 'receipt.pdf', 'mime' => 'application/pdf', 'size_bytes' => 7]);

        $this->actingAs($this->client)->get("/shared/{$this->project->id}/tasks/{$this->task->id}")->assertSee('drawing.pdf')->assertDontSee('receipt.pdf');
        $this->get("/shared/{$this->project->id}/files/{$file->id}")->assertOk();
        $this->get("/shared/{$this->project->id}/files/{$receipt->id}")->assertNotFound();
        $this->get("/orgs/{$this->organization->id}/attachments/{$file->id}")->assertNotFound();
    }

    public function test_a_guest_comments_only_when_allowed_and_loses_access_when_removed(): void
    {
        $this->shareWithClient();
        $comments = "/shared/{$this->project->id}/tasks/{$this->task->id}/comments";

        $this->actingAs($this->client)->post($comments, ['body' => 'When will this be done?'])->assertForbidden();
        $this->get("/shared/{$this->project->id}/tasks/{$this->task->id}")->assertDontSee('Add a comment');

        $guest = ProjectGuest::firstOrFail();
        $this->actingAs($this->owner)->put($this->url("/{$guest->id}"), ['can_comment' => 1])->assertRedirect();
        $this->actingAs($this->client)->post($comments, ['body' => 'When will this be done?'])->assertRedirect();
        $this->assertSame($this->client->id, Comment::firstOrFail()->user_id);
        $this->actingAs($this->owner)->get("/orgs/{$this->organization->id}/projects/{$this->project->id}/tasks/{$this->task->id}")->assertSee('When will this be done?')->assertSee('Hanna Client');

        $this->delete($this->url("/{$guest->id}"))->assertRedirect();
        $this->actingAs($this->client)->get("/shared/{$this->project->id}")->assertNotFound();
        $this->get('/shared')->assertDontSee('Fasil Hotel');
    }

    public function test_an_invitation_is_for_one_email_expires_and_can_be_withdrawn(): void
    {
        $this->actingAs($this->owner)->post($this->url(), ['email' => 'hanna@client.et'])->assertSessionHasNoErrors();
        $path = parse_url(session('guest_link'), PHP_URL_PATH);

        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get($path)->assertNotFound();
        $this->post($path)->assertNotFound();

        $this->actingAs($this->client)->get($path)->assertOk()->assertSee('Follow Fasil Hotel');
        GuestInvitation::query()->update(['expires_at' => now()->subMinute()]);
        $this->post($path)->assertNotFound();

        GuestInvitation::query()->update(['expires_at' => now()->addDay()]);
        $this->actingAs($this->owner)->delete("/orgs/{$this->organization->id}/projects/{$this->project->id}/guest-invitations/".GuestInvitation::firstOrFail()->id)->assertRedirect();
        $this->actingAs($this->client)->post($path)->assertNotFound();
        $this->assertSame(0, ProjectGuest::count());
    }

    public function test_only_managers_on_a_paid_plan_invite_and_members_are_not_made_guests(): void
    {
        $member = $this->addMember($this->organization, User::factory()->create(['email' => 'member@gondar.et']));

        $this->actingAs($member)->get($this->url())->assertForbidden();
        $this->post($this->url(), ['email' => 'x@y.et'])->assertForbidden();

        $this->actingAs($this->owner)->post($this->url(), ['email' => 'member@gondar.et'])->assertSessionHasErrors('email');

        $this->onPlan($this->organization, 'free');
        $this->post($this->url(), ['email' => 'hanna@client.et'])->assertSessionHasErrors('plan');
        $this->get($this->url())->assertForbidden()->assertSee('Guests is part of the Team plan.');
        $this->assertSame(0, GuestInvitation::count());
    }
}
