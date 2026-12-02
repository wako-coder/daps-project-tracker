<?php

namespace Tests\Feature\Collaboration;

use App\Enums\Role;
use App\Models\Attachment;
use App\Models\AuditEvent;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\Collaboration\AttachmentStore;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttachmentsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $admin;

    private User $member;

    private User $viewer;

    private Project $project;

    private Task $task;

    private string $disk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->disk = config('tracker.attachments_disk');
        Storage::fake($this->disk);

        $this->organization = Organization::factory()->create(['name' => 'Entoto Builders']);
        $this->owner = $this->addMember($this->organization, User::factory()->create(), Role::Owner);
        $this->admin = $this->addMember($this->organization, User::factory()->create(), Role::Admin);
        $this->member = $this->addMember($this->organization, User::factory()->create(['name' => 'Dawit Bekele']), Role::Member);
        $this->viewer = $this->addMember($this->organization, User::factory()->create(), Role::Viewer);
        $this->project = Project::factory()->for($this->organization)->create();
        $this->task = Task::factory()->for($this->project)->create();
    }

    private function uploadUrl(?Task $task = null): string
    {
        $task ??= $this->task;

        return "/orgs/{$this->organization->id}/projects/{$task->project_id}/tasks/{$task->id}/attachments";
    }

    private function fileUrl(Attachment $attachment, ?Organization $organization = null): string
    {
        return '/orgs/'.($organization ?? $this->organization)->id."/attachments/{$attachment->id}";
    }

    /** A file as a browser would send it: real content, and a name and type the client chose. */
    private function realFile(string $name, string $content, string $claimedType): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, $claimedType, null, true);
    }

    private function upload(User $user, ?UploadedFile $file = null, ?Task $task = null): Attachment
    {
        $this->actingAs($user)
            ->post($this->uploadUrl($task), ['file' => $file ?? UploadedFile::fake()->create('site plan.pdf', 120, 'application/pdf')])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        return Attachment::latest('id')->firstOrFail();
    }

    private function assertNothingStored(): void
    {
        $this->assertSame(0, Attachment::count());
        $this->assertSame([], Storage::disk($this->disk)->allFiles());
    }

    private function render(User $user): string
    {
        $this->actingAs($user);
        $role = $user->roleIn($this->organization);

        return Tenant::run($this->organization, fn () => view('tasks.partials.attachments', [
            'organization' => $this->organization,
            'project' => $this->project,
            'task' => $this->task,
            'role' => $role,
        ])->render());
    }

    public function test_a_writer_uploads_a_file_into_the_organizations_folder(): void
    {
        $this->actingAs($this->member)
            ->post($this->uploadUrl(), ['file' => UploadedFile::fake()->create('site plan.pdf', 120, 'application/pdf')])
            ->assertRedirect(route('tasks.show', [$this->organization, $this->project, $this->task]).'#files')
            ->assertSessionHas('status');

        $attachment = Attachment::sole();

        $this->assertMatchesRegularExpression(
            "#^org-{$this->organization->id}/tasks/{$this->task->id}/[0-9a-f-]{36}\\.pdf$#",
            $attachment->path,
        );
        Storage::disk($this->disk)->assertExists($attachment->path);
        $this->assertNotSame('public', $attachment->disk);
        $this->assertSame($this->disk, $attachment->disk);
        $this->assertSame($this->organization->id, $attachment->organization_id);
        $this->assertSame($this->project->id, $attachment->project_id);
        $this->assertSame('task', $attachment->attachable_type);
        $this->assertSame($this->task->id, $attachment->attachable_id);
        $this->assertSame($this->member->id, $attachment->uploaded_by);
        $this->assertSame('site plan.pdf', $attachment->original_name);
        $this->assertSame('application/pdf', $attachment->mime);
        $this->assertSame(120 * 1024, $attachment->size_bytes);

        $event = AuditEvent::where('action', 'attachment.uploaded')->sole();
        $this->assertSame('site plan.pdf', $event->subject_label);
        $this->assertSame($this->project->id, $event->project_id);

        foreach ([$this->owner, $this->admin] as $user) {
            $this->upload($user);
        }
        $this->assertSame(3, Attachment::count());
    }

    public function test_the_stored_name_and_type_come_from_the_content_not_from_the_client(): void
    {
        // Really a PDF, whatever the client says; and a name with a path in it.
        $attachment = $this->upload($this->member, $this->realFile('..\\..\\evil/photo.png', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n", 'image/png'));

        $this->assertStringEndsWith('.pdf', $attachment->path);
        $this->assertSame('application/pdf', $attachment->mime);
        $this->assertSame('photo.png', $attachment->original_name);
        $this->assertSame(["org-{$this->organization->id}/tasks/{$this->task->id}/".basename($attachment->path)], Storage::disk($this->disk)->allFiles());
    }

    public function test_ownership_never_comes_from_the_request(): void
    {
        $foreign = Organization::factory()->create();

        $this->actingAs($this->member)->post($this->uploadUrl(), [
            'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
            'organization_id' => $foreign->id,
            'project_id' => Project::factory()->for($foreign)->create()->id,
            'uploaded_by' => $this->admin->id,
            'disk' => 'public',
            'path' => 'index.html',
        ])->assertRedirect();

        $attachment = Attachment::sole();
        $this->assertSame($this->organization->id, $attachment->organization_id);
        $this->assertSame($this->project->id, $attachment->project_id);
        $this->assertSame($this->member->id, $attachment->uploaded_by);
        $this->assertSame($this->disk, $attachment->disk);
        $this->assertStringStartsWith("org-{$this->organization->id}/", $attachment->path);
    }

    public function test_a_wrong_type_is_rejected_and_nothing_is_stored(): void
    {
        $this->actingAs($this->member);

        $files = [
            UploadedFile::fake()->create('page.html', 5, 'text/html'),
            UploadedFile::fake()->create('drawing.svg', 5, 'image/svg+xml'),
            UploadedFile::fake()->create('tool.exe', 5, 'application/x-msdownload'),
            UploadedFile::fake()->create('script.php', 5, 'application/x-php'),
            UploadedFile::fake()->create('code.js', 5, 'text/javascript'),
            $this->realFile('drawing.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'image/png'),
        ];

        foreach ($files as $file) {
            $this->post($this->uploadUrl(), ['file' => $file])->assertSessionHasErrors('file');
        }

        $this->post($this->uploadUrl(), [])->assertSessionHasErrors('file');
        $this->post($this->uploadUrl(), ['file' => 'not a file'])->assertSessionHasErrors('file');

        $this->assertNothingStored();
    }

    public function test_a_file_over_20_megabytes_is_rejected_and_nothing_is_stored(): void
    {
        $this->actingAs($this->member)
            ->post($this->uploadUrl(), ['file' => UploadedFile::fake()->create('big.pdf', 20 * 1024 + 1, 'application/pdf')])
            ->assertSessionHasErrors('file');

        $this->assertNothingStored();

        $this->upload($this->member, UploadedFile::fake()->create('just-fits.pdf', 20 * 1024, 'application/pdf'));
    }

    public function test_html_named_as_a_pdf_is_rejected(): void
    {
        $file = $this->realFile('evil.pdf', '<!DOCTYPE html><html><body><script>alert(document.cookie)</script></body></html>', 'application/pdf');

        $this->actingAs($this->member)->post($this->uploadUrl(), ['file' => $file])->assertSessionHasErrors('file');

        $this->assertNothingStored();
    }

    public function test_the_file_is_removed_again_if_the_row_cannot_be_saved(): void
    {
        Attachment::creating(fn () => throw new \RuntimeException('Database is down.'));

        try {
            $this->actingAs($this->member)->withoutExceptionHandling()
                ->post($this->uploadUrl(), ['file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]);
            $this->fail('The upload should have failed.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Database is down.', $e->getMessage());
        } finally {
            Attachment::flushEventListeners();
            Attachment::clearBootedModels();
        }

        $this->assertNothingStored();
    }

    public function test_a_viewer_cannot_upload_or_delete(): void
    {
        $attachment = $this->upload($this->member);

        $this->actingAs($this->viewer);
        $this->post($this->uploadUrl(), ['file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertForbidden();
        $this->delete($this->fileUrl($attachment))->assertForbidden();

        $this->assertSame(1, Attachment::count());
        Storage::disk($this->disk)->assertExists($attachment->path);

        $html = $this->render($this->viewer);
        $this->assertStringContainsString('site plan.pdf', $html);
        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringNotContainsString('type="file"', $html);
    }

    public function test_every_member_downloads_a_file_as_an_attachment(): void
    {
        $attachment = $this->upload($this->member, $this->realFile('Site "plan" ሪፖርት.pdf', "%PDF-1.4\nreal content\n%%EOF\n", 'application/pdf'));

        foreach ([$this->viewer, $this->member, $this->admin, $this->owner] as $user) {
            $response = $this->actingAs($user)->get($this->fileUrl($attachment))->assertOk();

            $this->assertStringStartsWith('attachment; filename=', $response->headers->get('Content-Disposition'));
            $this->assertStringContainsString('.pdf', $response->headers->get('Content-Disposition'));
            $response->assertHeader('X-Content-Type-Options', 'nosniff');
            $response->assertHeader('Content-Type', 'application/octet-stream');
            $this->assertSame("%PDF-1.4\nreal content\n%%EOF\n", $response->streamedContent());
        }
    }

    public function test_a_file_on_an_s3_disk_is_downloaded_through_a_short_lived_link(): void
    {
        config(['tracker.attachments_disk' => 's3']);
        Storage::fake('s3');
        $this->travelTo(now()->startOfSecond());

        $attachment = $this->upload($this->member);
        $this->assertSame('s3', $attachment->disk);
        Storage::disk('s3')->assertExists($attachment->path);

        $location = $this->actingAs($this->viewer)->get($this->fileUrl($attachment))->assertRedirect()->headers->get('Location');

        $this->assertStringContainsString($attachment->path, $location);
        $this->assertStringContainsString('expiration='.now()->addMinutes(5)->getTimestamp(), $location);
    }

    public function test_another_organizations_attachment_id_is_not_found(): void
    {
        $attachment = $this->upload($this->member);

        // Someone who belongs to both organizations, asking through the wrong one.
        $foreign = Organization::factory()->create();
        $this->addMember($foreign, $this->admin, Role::Owner);

        $this->actingAs($this->admin);
        $this->get($this->fileUrl($attachment, $foreign))->assertNotFound();
        $this->delete($this->fileUrl($attachment, $foreign))->assertNotFound();

        // Someone who belongs only to the other organization.
        $outsider = $this->addMember($foreign, User::factory()->create(), Role::Admin);

        $this->actingAs($outsider);
        $this->get($this->fileUrl($attachment))->assertNotFound();
        $this->delete($this->fileUrl($attachment))->assertNotFound();
        $this->get($this->fileUrl($attachment, $foreign))->assertNotFound();
        $this->delete($this->fileUrl($attachment, $foreign))->assertNotFound();
        $this->post($this->uploadUrl(), ['file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertNotFound();
        $this->get("/orgs/{$this->organization->id}/projects/{$this->project->id}/files")->assertNotFound();

        $this->assertModelExists($attachment);
        Storage::disk($this->disk)->assertExists($attachment->path);
        $this->assertCount(1, Storage::disk($this->disk)->allFiles());
    }

    public function test_a_task_from_another_organization_cannot_receive_a_file(): void
    {
        $foreign = Organization::factory()->create();
        $this->addMember($foreign, $this->member, Role::Owner);
        $foreignTask = Task::factory()->for(Project::factory()->for($foreign))->create();

        $this->actingAs($this->member)
            ->post("/orgs/{$this->organization->id}/projects/{$this->project->id}/tasks/{$foreignTask->id}/attachments", ['file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])
            ->assertNotFound();

        $this->assertNothingStored();
    }

    public function test_only_the_uploader_or_a_manager_deletes_and_the_file_is_removed(): void
    {
        $byMember = $this->upload($this->member);
        $byAdmin = $this->upload($this->admin);
        $another = $this->upload($this->member);
        $other = $this->addMember($this->organization, User::factory()->create(), Role::Member);

        $this->actingAs($other)->delete($this->fileUrl($byMember))->assertForbidden();
        $this->actingAs($this->member)->delete($this->fileUrl($byAdmin))->assertForbidden();
        $this->assertSame(3, Attachment::count());
        $this->assertCount(3, Storage::disk($this->disk)->allFiles());

        $this->actingAs($this->member)->delete($this->fileUrl($byMember))
            ->assertRedirect(route('tasks.show', [$this->organization, $this->project, $this->task]).'#files');
        Storage::disk($this->disk)->assertMissing($byMember->path);
        $this->assertModelMissing($byMember);

        $this->actingAs($this->admin)->delete($this->fileUrl($another))->assertRedirect();
        $this->actingAs($this->owner)->delete($this->fileUrl($byAdmin))->assertRedirect();

        $this->assertNothingStored();
        $this->assertSame(3, AuditEvent::where('action', 'attachment.deleted')->where('project_id', $this->project->id)->where('subject_label', 'site plan.pdf')->count());

        $this->actingAs($this->member)->get($this->fileUrl($byMember))->assertNotFound();
    }

    public function test_the_partial_lists_files_and_shows_each_person_what_they_may_do(): void
    {
        $this->assertStringContainsString('No files attached yet.', $this->render($this->member));

        $mine = $this->upload($this->member, UploadedFile::fake()->create('<i>plan.pdf', 1536, 'application/pdf'));
        $this->upload($this->admin, UploadedFile::fake()->create('photo.png', 3, 'image/png'));

        $html = $this->render($this->member);
        $this->assertStringContainsString('id="files"', $html);
        $this->assertStringContainsString('enctype="multipart/form-data"', $html);
        $this->assertStringContainsString('href="'.route('attachments.show', [$this->organization, $mine]).'"', $html);
        $this->assertStringContainsString('&lt;i&gt;plan.pdf', $html);
        $this->assertStringNotContainsString('<i>plan', $html);
        $this->assertStringContainsString('1.5 MB', $html);
        $this->assertStringContainsString('3 KB', $html);
        $this->assertStringContainsString('Dawit Bekele', $html);
        // A member deletes only their own file; a manager deletes both.
        $this->assertSame(1, substr_count($html, 'name="_method" value="DELETE"'));
        $this->assertSame(2, substr_count($this->render($this->admin), 'name="_method" value="DELETE"'));
    }

    public function test_sizes_are_shown_in_a_readable_unit(): void
    {
        $this->assertSame('512 B', AttachmentStore::readableSize(512));
        $this->assertSame('2 KB', AttachmentStore::readableSize(2048));
        $this->assertSame('1.5 MB', AttachmentStore::readableSize(1572864));
        $this->assertSame('20 MB', AttachmentStore::readableSize(20 * 1024 * 1024));
    }

    public function test_the_project_files_page_lists_only_that_projects_files(): void
    {
        $otherProject = Project::factory()->for($this->organization)->create();
        $otherTask = Task::factory()->for($otherProject)->create(['title' => 'Other project task']);
        $this->task->update(['title' => 'Pour the foundation']);

        $this->upload($this->member, UploadedFile::fake()->create('foundation.pdf', 10, 'application/pdf'));
        $this->upload($this->member, UploadedFile::fake()->create('elsewhere.pdf', 10, 'application/pdf'), $otherTask);

        $foreign = Organization::factory()->create();
        $foreignTask = Task::factory()->for(Project::factory()->for($foreign))->create();
        $foreignTask->attachments()->create([
            'organization_id' => $foreign->id, 'project_id' => $this->project->id, 'disk' => $this->disk,
            'path' => 'org-0/x.pdf', 'original_name' => 'foreign.pdf', 'mime' => 'application/pdf', 'size_bytes' => 1,
        ]);

        $url = "/orgs/{$this->organization->id}/projects/{$this->project->id}/files";

        foreach ([$this->viewer, $this->member, $this->admin] as $user) {
            $this->actingAs($user)->get($url)
                ->assertOk()
                ->assertSee('foundation.pdf')
                ->assertSee('Pour the foundation')
                ->assertSee($this->task->reference())
                ->assertDontSee('elsewhere.pdf')
                ->assertDontSee('foreign.pdf');
        }

        $this->actingAs($this->member)
            ->get("/orgs/{$this->organization->id}/projects/{$otherProject->id}/files")
            ->assertOk()->assertSee('elsewhere.pdf')->assertDontSee('foundation.pdf');
    }

    public function test_the_project_files_page_is_newest_first_paginated_and_has_an_empty_state(): void
    {
        $url = "/orgs/{$this->organization->id}/projects/{$this->project->id}/files";

        $this->actingAs($this->viewer)->get($url)->assertOk()->assertSee('No files in this project yet.');

        foreach (range(1, 26) as $n) {
            $this->task->attachments()->create([
                'organization_id' => $this->organization->id, 'project_id' => $this->project->id, 'uploaded_by' => $this->member->id,
                'disk' => $this->disk, 'path' => "org-{$this->organization->id}/tasks/{$this->task->id}/{$n}.pdf",
                'original_name' => "drawing-{$n}.pdf", 'mime' => 'application/pdf', 'size_bytes' => 1000,
                'created_at' => now()->subMinutes(100 - $n),
            ]);
        }

        $this->actingAs($this->viewer)->get($url)->assertOk()
            ->assertSeeInOrder(['drawing-26.pdf', 'drawing-25.pdf', 'drawing-2.pdf'])
            ->assertDontSee('drawing-1.pdf');
        $this->actingAs($this->viewer)->get($url.'?page=2')->assertOk()->assertSee('drawing-1.pdf')->assertDontSee('drawing-26.pdf');
    }
}
